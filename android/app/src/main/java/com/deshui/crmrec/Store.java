package com.deshui.crmrec;

import android.content.Context;
import android.content.SharedPreferences;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

/**
 * 本地配置、Token 会话、已上传记录、失败重试队列与运行日志
 * 注意：不持久化保存明文密码，仅保存 API Token。
 */
final class Store {
    static final String DEFAULT_DIR = "/storage/emulated/0/MIUI/sound_recorder/call_rec";

    private final SharedPreferences sp;

    Store(Context ctx) {
        sp = ctx.getApplicationContext().getSharedPreferences("crmrec", Context.MODE_PRIVATE);
    }

    // ---- 服务器与配置 ----
    static boolean isServerLocked() {
        return BuildConfig.LOCK_SERVER && BuildConfig.SERVER_URL != null && !BuildConfig.SERVER_URL.isEmpty();
    }

    String server() {
        if (isServerLocked()) return BuildConfig.SERVER_URL;
        return sp.getString("server", "");
    }
    String dir() { return sp.getString("dir", DEFAULT_DIR); }
    boolean enabled() { return sp.getBoolean("enabled", false); }
    long since() { return sp.getLong("since", 0L); }
    boolean callEndPrompt() { return sp.getBoolean("call_end_prompt", false); }
    int totalUploaded() { return sp.getInt("total_uploaded", 0); }
    String lastSyncAt() { return sp.getString("last_sync_at", ""); }

    void saveServer(String server, String dir) {
        SharedPreferences.Editor e = sp.edit()
                .putString("dir", (dir == null || dir.trim().isEmpty()) ? DEFAULT_DIR : dir.trim());
        if (!isServerLocked()) {
            e.putString("server", server == null ? "" : server.trim());
        }
        e.apply();
    }

    void setCallEndPrompt(boolean on) {
        sp.edit().putBoolean("call_end_prompt", on).apply();
    }

    // ---- 登录会话（仅存 Token） ----
    String token() { return sp.getString("token", ""); }
    String user() { return sp.getString("user", ""); }
    String realName() { return sp.getString("real_name", user()); }
    String roleName() { return sp.getString("role_name", ""); }
    String department() { return sp.getString("department", ""); }
    boolean canViewPool() { return sp.getBoolean("can_view_pool", true); }

    void saveLogin(String token, String user) {
        sp.edit().putString("token", token).putString("user", user).apply();
    }

    void saveProfile(String realName, String roleName, String dept) {
        sp.edit()
                .putString("real_name", realName == null ? "" : realName)
                .putString("role_name", roleName == null ? "" : roleName)
                .putString("department", dept == null ? "" : dept)
                .apply();
    }

    void setCanViewPool(boolean can) {
        sp.edit().putBoolean("can_view_pool", can).apply();
    }

    synchronized void clearToken() { sp.edit().remove("token").apply(); }

    synchronized void clearSession() {
        sp.edit()
                .remove("token")
                .remove("real_name")
                .remove("role_name")
                .remove("department")
                .apply();
    }

    String lastCallState() { return sp.getString("last_call_state", "IDLE"); }
    void setLastCallState(String state) { sp.edit().putString("last_call_state", state == null ? "IDLE" : state).apply(); }

    // ---- 同步状态 ----
    /** 开启同步：只上传开启之后产生的录音，不翻历史 */
    void setEnabled(boolean on) {
        SharedPreferences.Editor e = sp.edit().putBoolean("enabled", on);
        if (on) { e.putLong("since", System.currentTimeMillis() - 60_000L); }
        e.apply();
    }

    synchronized boolean isDone(String key) { return sp.getStringSet("done", new HashSet<>()).contains(key); }

    synchronized void markDone(String key) {
        Set<String> s = new HashSet<>(sp.getStringSet("done", new HashSet<>()));
        s.add(key);
        int count = sp.getInt("total_uploaded", 0) + 1;
        String now = new SimpleDateFormat("MM-dd HH:mm:ss", Locale.CHINA).format(new Date());
        SharedPreferences.Editor ed = sp.edit()
                .putStringSet("done", s)
                .putInt("total_uploaded", count)
                .putString("last_sync_at", now);
        try {
            JSONArray old = new JSONArray(sp.getString("pending_queue", "[]"));
            JSONArray next = new JSONArray();
            for (int i = 0; i < old.length(); i++) {
                JSONObject item = old.optJSONObject(i);
                if (item != null && !key.equals(item.optString("key"))) {
                    next.put(item);
                }
            }
            ed.putString("pending_queue", next.toString());
        } catch (Exception ignored) { /* ignore */ }
        ed.apply();
    }

    // ---- 持久化失败重试队列 ----
    synchronized List<JSONObject> pendingList() {
        List<JSONObject> out = new ArrayList<>();
        try {
            JSONArray arr = new JSONArray(sp.getString("pending_queue", "[]"));
            for (int i = 0; i < arr.length(); i++) {
                JSONObject obj = arr.optJSONObject(i);
                if (obj != null) out.add(obj);
            }
        } catch (Exception ignored) { /* ignore */ }
        return out;
    }

    synchronized int pendingCount() {
        return pendingList().size();
    }

    synchronized void upsertPending(String key, String path, String name, int fails, String error) {
        try {
            JSONArray old = new JSONArray(sp.getString("pending_queue", "[]"));
            JSONArray next = new JSONArray();
            boolean replaced = false;
            JSONObject entry = new JSONObject();
            entry.put("key", key);
            entry.put("path", path);
            entry.put("name", name);
            entry.put("fails", fails);
            entry.put("error", error == null ? "" : error);
            entry.put("updated_at", System.currentTimeMillis());

            for (int i = 0; i < old.length(); i++) {
                JSONObject item = old.optJSONObject(i);
                if (item == null) continue;
                if (key.equals(item.optString("key"))) {
                    next.put(entry);
                    replaced = true;
                } else {
                    next.put(item);
                }
            }
            if (!replaced) next.put(entry);
            sp.edit().putString("pending_queue", next.toString()).apply();
        } catch (Exception ignored) { /* ignore */ }
    }

    synchronized void removePending(String key) {
        try {
            JSONArray old = new JSONArray(sp.getString("pending_queue", "[]"));
            JSONArray next = new JSONArray();
            for (int i = 0; i < old.length(); i++) {
                JSONObject item = old.optJSONObject(i);
                if (item != null && !key.equals(item.optString("key"))) {
                    next.put(item);
                }
            }
            sp.edit().putString("pending_queue", next.toString()).apply();
        } catch (Exception ignored) { /* ignore */ }
    }

    synchronized void resetPendingRetry(String key) {
        try {
            JSONArray old = new JSONArray(sp.getString("pending_queue", "[]"));
            for (int i = 0; i < old.length(); i++) {
                JSONObject item = old.optJSONObject(i);
                if (item != null && key.equals(item.optString("key"))) {
                    item.put("fails", 0);
                    item.put("updated_at", 0L);
                }
            }
            sp.edit().putString("pending_queue", old.toString()).apply();
        } catch (Exception ignored) { /* ignore */ }
    }

    synchronized void clearPending() {
        sp.edit().putString("pending_queue", "[]").apply();
    }

    // ---- 日志 ----
    synchronized void log(String msg) {
        String line = new SimpleDateFormat("MM-dd HH:mm:ss", Locale.CHINA).format(new Date()) + "  " + msg;
        String old = sp.getString("log", "");
        String[] lines = old.isEmpty() ? new String[0] : old.split("\n");
        StringBuilder sb = new StringBuilder(line);
        for (int i = 0; i < Math.min(lines.length, 79); i++) { sb.append('\n').append(lines[i]); }
        sp.edit().putString("log", sb.toString()).apply();
    }

    String logs() { return sp.getString("log", "（暂无记录）"); }

    void clearLogs() { sp.edit().remove("log").apply(); }
}
