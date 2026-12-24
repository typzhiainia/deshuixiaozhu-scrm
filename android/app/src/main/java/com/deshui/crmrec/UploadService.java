package com.deshui.crmrec;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.media.MediaMetadataRetriever;
import android.os.Build;
import android.os.IBinder;

import java.io.File;
import java.security.MessageDigest;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.HashMap;
import java.util.Locale;
import java.util.Map;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/** 前台常驻：定时扫描小米通话录音目录，新文件自动上传 */
public class UploadService extends Service {
    private static final long SCAN_MS = 20_000L;
    private static final int MAX_FAIL = 5;
    private static final String CHANNEL = "crmrec";

    private static final Pattern PHONE_PAREN = Pattern.compile("\\((\\+?\\d{5,})\\)");
    private static final Pattern PHONE_AT = Pattern.compile("@(\\+?\\d{5,})");
    private static final Pattern NAME_AT = Pattern.compile("@([^()_\\d][^()_]*?)(?:\\(|_)");
    private static final Pattern TIME = Pattern.compile("(\\d{8})[_-]?(\\d{6})");

    private volatile boolean running;
    private Thread worker;
    private Store store;
    private final Map<String, Integer> fails = new HashMap<>();
    private final Map<String, Long> lastSize = new HashMap<>();

    static void start(Context ctx) {
        Intent i = new Intent(ctx, UploadService.class);
        if (Build.VERSION.SDK_INT >= 26) { ctx.startForegroundService(i); } else { ctx.startService(i); }
    }

    static void stop(Context ctx) { ctx.stopService(new Intent(ctx, UploadService.class)); }

    @Override public IBinder onBind(Intent intent) { return null; }

    @Override public int onStartCommand(Intent intent, int flags, int startId) {
        store = new Store(this);
        startForeground(1, buildNotification("录音同步运行中"));
        if (!running) {
            running = true;
            worker = new Thread(this::loop, "crmrec-scan");
            worker.start();
            store.log("同步服务已启动，监听：" + store.dir());
        }
        return START_STICKY;
    }

    @Override public void onDestroy() {
        running = false;
        if (worker != null) { worker.interrupt(); }
        super.onDestroy();
    }

    private Notification buildNotification(String text) {
        if (Build.VERSION.SDK_INT >= 26) {
            NotificationManager nm = getSystemService(NotificationManager.class);
            nm.createNotificationChannel(new NotificationChannel(CHANNEL, "录音同步", NotificationManager.IMPORTANCE_LOW));
        }
        Notification.Builder b = Build.VERSION.SDK_INT >= 26
                ? new Notification.Builder(this, CHANNEL) : new Notification.Builder(this);
        return b.setContentTitle("客资录音同步").setContentText(text)
                .setSmallIcon(android.R.drawable.stat_sys_upload).setOngoing(true).build();
    }

    private void loop() {
        while (running) {
            try { scan(); } catch (Throwable t) { store.log("扫描异常：" + t.getMessage()); }
            try { Thread.sleep(SCAN_MS); } catch (InterruptedException e) { return; }
        }
    }

    private void scan() {
        if (store.server().isEmpty() || store.token().isEmpty()) { return; }
        File dir = new File(store.dir());
        File[] files = dir.listFiles();
        if (files == null) {
            store.log("无法读取目录（请确认已授予「所有文件访问」权限且路径正确）");
            return;
        }
        for (File f : files) {
            if (!running) { return; }
            if (!f.isFile() || !isAudio(f.getName())) { continue; }
            if (f.lastModified() < store.since()) { continue; }

            String key = f.getName() + "|" + f.length();
            if (store.isDone(key)) { continue; }
            if (fails.getOrDefault(key, 0) >= MAX_FAIL) { continue; }

            // 文件还在写入（大小仍在变化 / 刚刚修改过）则下一轮再处理
            Long prev = lastSize.put(key, f.length());
            if (prev == null || prev != f.length() || System.currentTimeMillis() - f.lastModified() < 8_000L) { continue; }

            if (!uploadOne(f, key)) { return; }   // 登录失效时停止本轮
        }
    }

    /** @return false 表示应中止本轮（如登录失效） */
    private boolean uploadOne(File f, String key) {
        String name = f.getName();
        Map<String, String> fields = new HashMap<>();
        fields.put("call_id", sha1(key));
        fields.put("phone", firstGroup(PHONE_PAREN, name, firstGroup(PHONE_AT, name, "")));
        String who = firstGroup(NAME_AT, name, "");
        if (!who.isEmpty() && !who.matches("[\\d+]+")) { fields.put("customer_name", who); }
        fields.put("call_time", parseTime(name, f.lastModified()));
        fields.put("duration", String.valueOf(durationSec(f)));

        Api.Result r = Api.upload(store.server(), store.token(), f, fields);
        if (r.ok()) {
            store.markDone(key);
            store.log("上传成功：" + name);
            return true;
        }
        if (r.status == 401) {
            store.clearToken();
            store.log("登录已失效，请打开 App 重新登录");
            return false;
        }
        // 相同 call_id 已存在 = 之前已传过，视为成功
        if (r.message.contains("已存在")) {
            store.markDone(key);
            store.log("服务器已有该录音，跳过：" + name);
            return true;
        }
        int n = fails.getOrDefault(key, 0) + 1;
        fails.put(key, n);
        store.log("上传失败(" + n + "/" + MAX_FAIL + ")：" + name + " — " + r.message);
        return true;
    }

    private static boolean isAudio(String n) {
        String s = n.toLowerCase(Locale.ROOT);
        return s.endsWith(".mp3") || s.endsWith(".m4a") || s.endsWith(".amr")
                || s.endsWith(".wav") || s.endsWith(".aac") || s.endsWith(".3gp");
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
