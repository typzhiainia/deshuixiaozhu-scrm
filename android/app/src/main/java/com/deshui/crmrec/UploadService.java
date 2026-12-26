package com.deshui.crmrec;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.media.MediaMetadataRetriever;
import android.net.ConnectivityManager;
import android.net.NetworkInfo;
import android.os.Build;
import android.os.IBinder;

import org.json.JSONObject;

import java.io.File;
import java.security.MessageDigest;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * 前台常驻同步服务：
 * - 多品牌手机录音目录与文件名解析（小米/华为/荣耀/OPPO/vivo/三星/通用）
 * - 自动识别呼入 / 呼出方向
 * - 持久化失败重试队列 + 网络状态检测 + 退避冷却
 * - 实时通知栏展示「已传 / 待重试」状态
 */
public class UploadService extends Service {
    public static final String ACTION_SCAN_NOW = "com.deshui.crmrec.SCAN_NOW";
    public static final String ACTION_RETRY_NOW = "com.deshui.crmrec.RETRY_NOW";

    private static final long SCAN_MS = 20_000L;
    private static final int MAX_FAIL = 5;
    private static final long RETRY_COOLDOWN_MS = 60_000L;
    private static final String CHANNEL = "crmrec";
    private static final int NOTIF_ID = 1;

    private static final Pattern PHONE_PAREN = Pattern.compile("\\((\\+?\\d{5,})\\)");
    private static final Pattern PHONE_AT = Pattern.compile("@(\\+?\\d{5,})");
    private static final Pattern PHONE_ANY = Pattern.compile("(?<!\\d)(1[3-9]\\d{9}|0\\d{2,3}-?\\d{7,8})(?!\\d)");
    private static final Pattern NAME_AT = Pattern.compile("@([^()_\\d][^()_]*?)(?:\\(|_)");
    private static final Pattern TIME = Pattern.compile("(\\d{8})[_-]?(\\d{6})");

    private volatile boolean running;
    private volatile boolean wakeUp;
    private Thread worker;
    private Store store;
    private final Map<String, Long> lastSize = new HashMap<>();

    static void start(Context ctx) {
        Intent i = new Intent(ctx, UploadService.class);
        if (Build.VERSION.SDK_INT >= 26) { ctx.startForegroundService(i); } else { ctx.startService(i); }
    }

    static void stop(Context ctx) { ctx.stopService(new Intent(ctx, UploadService.class)); }

    static void triggerScan(Context ctx) {
        Intent i = new Intent(ctx, UploadService.class);
        i.setAction(ACTION_SCAN_NOW);
        if (Build.VERSION.SDK_INT >= 26) { ctx.startForegroundService(i); } else { ctx.startService(i); }
    }

    static void triggerRetry(Context ctx) {
        Intent i = new Intent(ctx, UploadService.class);
        i.setAction(ACTION_RETRY_NOW);
        if (Build.VERSION.SDK_INT >= 26) { ctx.startForegroundService(i); } else { ctx.startService(i); }
    }

    @Override public IBinder onBind(Intent intent) { return null; }

    @Override public int onStartCommand(Intent intent, int flags, int startId) {
        store = new Store(this);
        String action = intent == null ? null : intent.getAction();
        startForeground(NOTIF_ID, buildNotification(statusSummary()));

        if (ACTION_RETRY_NOW.equals(action)) {
            for (JSONObject item : store.pendingList()) {
                store.resetPendingRetry(item.optString("key"));
            }
            wakeUp = true;
            store.log("已触发失败队列立即重试");
        } else if (ACTION_SCAN_NOW.equals(action)) {
            wakeUp = true;
            store.log("已触发立即扫描");
        }

        if (!running) {
            running = true;
            worker = new Thread(this::loop, "crmrec-scan");
            worker.start();
            store.log("同步服务已启动，监听：" + store.dir());
        } else if (wakeUp && worker != null) {
            worker.interrupt();
        }
        return START_STICKY;
    }

    @Override public void onDestroy() {
        running = false;
        if (worker != null) { worker.interrupt(); }
        super.onDestroy();
    }

    private String statusSummary() {
        int pending = store == null ? 0 : store.pendingCount();
        int total = store == null ? 0 : store.totalUploaded();
        if (pending > 0) {
            return "已传 " + total + " · 待重试 " + pending + " 条";
        }
        return "运行中 · 累计已传 " + total + " 条";
    }

    private void updateNotification(String text) {
        NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        if (nm != null) {
            nm.notify(NOTIF_ID, buildNotification(text));
        }
    }

    private Notification buildNotification(String text) {
        if (Build.VERSION.SDK_INT >= 26) {
            NotificationManager nm = getSystemService(NotificationManager.class);
            if (nm != null) {
                nm.createNotificationChannel(new NotificationChannel(CHANNEL, "录音同步", NotificationManager.IMPORTANCE_LOW));
            }
        }
        Intent openApp = new Intent(this, MainActivity.class);
        int piFlags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 23 ? PendingIntent.FLAG_IMMUTABLE : 0);
        PendingIntent pi = PendingIntent.getActivity(this, 0, openApp, piFlags);

        Notification.Builder b = Build.VERSION.SDK_INT >= 26
                ? new Notification.Builder(this, CHANNEL) : new Notification.Builder(this);
        return b.setContentTitle("客资录音同步")
                .setContentText(text)
                .setContentIntent(pi)
                .setSmallIcon(android.R.drawable.stat_sys_upload)
                .setOngoing(true)
                .build();
    }

    private void loop() {
        while (running) {
            wakeUp = false;
            try {
                if (isNetworkOnline()) {
                    processRetryQueue();
                    scan();
                }
                updateNotification(statusSummary());
            } catch (Throwable t) {
                store.log("扫描异常：" + t.getMessage());
            }
            if (!wakeUp) {
                try { Thread.sleep(SCAN_MS); } catch (InterruptedException ignored) { /* 立即唤醒或退出 */ }
            }
        }
    }

    private boolean isNetworkOnline() {
        try {
            ConnectivityManager cm = (ConnectivityManager) getSystemService(Context.CONNECTIVITY_SERVICE);
            if (cm == null) return true;
            NetworkInfo info = cm.getActiveNetworkInfo();
            return info != null && info.isConnected();
        } catch (Exception e) {
            return true;
        }
    }

    private void processRetryQueue() {
        if (store.server().isEmpty() || store.token().isEmpty()) return;
        List<JSONObject> queue = store.pendingList();
        long now = System.currentTimeMillis();
        for (JSONObject item : queue) {
            if (!running) return;
            String key = item.optString("key", "");
            String path = item.optString("path", "");
            int fails = item.optInt("fails", 0);
            long updatedAt = item.optLong("updated_at", 0L);

            if (key.isEmpty() || path.isEmpty()) continue;
            if (store.isDone(key)) { store.removePending(key); continue; }
            if (fails >= MAX_FAIL) continue;
            // 指数退避：至少等待 RETRY_COOLDOWN_MS * max(1, fails)
            if (updatedAt > 0 && now - updatedAt < RETRY_COOLDOWN_MS * Math.max(1, fails)) continue;

            File f = new File(path);
            if (!f.exists() || !f.isFile()) {
                store.removePending(key);
                store.log("待传文件已不存在，移出队列：" + item.optString("name", path));
                continue;
            }
            if (!uploadOne(f, key, fails)) return;
        }
    }

    private void scan() {
        if (store.server().isEmpty() || store.token().isEmpty()) { return; }
        File dir = new File(store.dir());
        File[] files = dir.listFiles();
        if (files == null) {
            store.log("无法读取目录（请确认已授予「所有文件访问」权限且路径正确）");
            updateNotification("目录不可读，请检查权限与路径");
            return;
        }
        for (File f : files) {
            if (!running) { return; }
            if (!f.isFile() || !isAudio(f.getName())) { continue; }
            if (f.lastModified() < store.since()) { continue; }

            String key = f.getName() + "|" + f.length();
            if (store.isDone(key)) { continue; }

            // 已在重试队列中的文件交给 processRetryQueue 控制退避
            boolean inQueue = false;
            for (JSONObject q : store.pendingList()) {
                if (key.equals(q.optString("key"))) { inQueue = true; break; }
            }
            if (inQueue) continue;

            // 文件还在写入（大小仍在变化 / 刚刚修改过）则下一轮再处理
            Long prev = lastSize.put(key, f.length());
            if (prev == null || prev != f.length() || System.currentTimeMillis() - f.lastModified() < 8_000L) { continue; }

            if (!uploadOne(f, key, 0)) { return; }
        }
    }

    /** @return false 表示应中止本轮（如登录失效） */
    private boolean uploadOne(File f, String key, int prevFails) {
        String name = f.getName();
        Map<String, String> fields = new HashMap<>();
        fields.put("call_id", sha1(key));

        String phone = parsePhone(name);
        if (!phone.isEmpty()) fields.put("phone", phone);

        String who = firstGroup(NAME_AT, name, "");
        if (!who.isEmpty() && !who.matches("[\\d+\\-]+")) { fields.put("customer_name", who); }

        fields.put("direction", parseDirection(name));
        fields.put("call_time", parseTime(name, f.lastModified()));
        fields.put("duration", String.valueOf(durationSec(f)));

        Api.Result r = Api.upload(store.server(), store.token(), f, fields);
        if (r.ok()) {
            store.markDone(key);
            store.log("上传成功：" + name + (phone.isEmpty() ? "" : " (" + phone + ")"));
            return true;
        }
        if (r.status == 401) {
            store.clearSession();
            store.log("登录已失效，请打开 App 重新登录");
            updateNotification("登录已失效，请重新登录");
            return false;
        }
        // 相同 call_id 已存在 = 之前已传过，视为成功
        if (r.message.contains("已存在")) {
            store.markDone(key);
            store.log("服务器已有该录音，跳过：" + name);
            return true;
        }
        int n = prevFails + 1;
        store.upsertPending(key, f.getAbsolutePath(), name, n, r.message);
        store.log("上传失败(" + n + "/" + MAX_FAIL + ")：" + name + " — " + r.message);
        return true;
    }

    private static boolean isAudio(String n) {
        String s = n.toLowerCase(Locale.ROOT);
        return s.endsWith(".mp3") || s.endsWith(".m4a") || s.endsWith(".amr")
                || s.endsWith(".wav") || s.endsWith(".aac") || s.endsWith(".3gp") || s.endsWith(".ogg");
    }

    private static String parsePhone(String name) {
        String p = firstGroup(PHONE_PAREN, name, "");
        if (p.isEmpty()) p = firstGroup(PHONE_AT, name, "");
        if (p.isEmpty()) p = firstGroup(PHONE_ANY, name, "");
        return p.replaceAll("[^0-9+]", "");
    }

    private static String parseDirection(String name) {
        String low = name.toLowerCase(Locale.ROOT);
        if (low.contains("来电") || low.contains("呼入") || low.contains("incoming") || low.contains("_in_")) {
            return "inbound";
        }
        return "outbound";
    }

    private static String firstGroup(Pattern p, String s, String def) {
        Matcher m = p.matcher(s);
        return m.find() ? m.group(1).trim() : def;
    }

    private static String parseTime(String name, long fallback) {
        Matcher m = TIME.matcher(name);
        SimpleDateFormat out = new SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.CHINA);
        if (m.find()) {
            try {
                Date d = new SimpleDateFormat("yyyyMMddHHmmss", Locale.CHINA).parse(m.group(1) + m.group(2));
                if (d != null) { return out.format(d); }
            } catch (Exception ignored) { /* 用文件时间 */ }
        }
        return out.format(new Date(fallback));
    }

    private static int durationSec(File f) {
        MediaMetadataRetriever r = new MediaMetadataRetriever();
        try {
            r.setDataSource(f.getAbsolutePath());
            String d = r.extractMetadata(MediaMetadataRetriever.METADATA_KEY_DURATION);
            return d == null ? 0 : (int) (Long.parseLong(d) / 1000L);
        } catch (Exception e) {
            return 0;
        } finally {
            try { r.release(); } catch (Exception ignored) { /* ignore */ }
        }
    }

    private static String sha1(String s) {
        try {
            byte[] h = MessageDigest.getInstance("SHA-1").digest(s.getBytes("UTF-8"));
            StringBuilder sb = new StringBuilder("and-");
            for (byte b : h) { sb.append(String.format("%02x", b)); }
            return sb.toString();
        } catch (Exception e) {
            return "and-" + s.hashCode();
        }
    }
}
