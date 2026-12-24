package com.deshui.crmrec;

import android.content.Context;
import android.content.SharedPreferences;

import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.HashSet;
import java.util.Locale;
import java.util.Set;

/** 本地配置、已上传记录与运行日志 */
final class Store {
    static final String DEFAULT_DIR = "/storage/emulated/0/MIUI/sound_recorder/call_rec";

    private final SharedPreferences sp;

    Store(Context ctx) {
        sp = ctx.getApplicationContext().getSharedPreferences("crmrec", Context.MODE_PRIVATE);
    }

    String server() { return sp.getString("server", ""); }
    String token() { return sp.getString("token", ""); }
    String user() { return sp.getString("user", ""); }
    String dir() { return sp.getString("dir", DEFAULT_DIR); }
    boolean enabled() { return sp.getBoolean("enabled", false); }
    long since() { return sp.getLong("since", 0L); }

    void saveServer(String server, String dir) {
        sp.edit().putString("server", server).putString("dir", dir).apply();
    }

    void saveLogin(String token, String user) {
        sp.edit().putString("token", token).putString("user", user).apply();
    }

    void clearToken() { sp.edit().remove("token").apply(); }

    /** 开启同步：只上传开启之后产生的录音，不翻历史 */
    void setEnabled(boolean on) {
        SharedPreferences.Editor e = sp.edit().putBoolean("enabled", on);
        if (on) { e.putLong("since", System.currentTimeMillis() - 60_000L); }
        e.apply();
    }

    boolean isDone(String key) { return sp.getStringSet("done", new HashSet<>()).contains(key); }

    void markDone(String key) {
        Set<String> s = new HashSet<>(sp.getStringSet("done", new HashSet<>()));
        s.add(key);
        sp.edit().putStringSet("done", s).apply();
    }

    synchronized void log(String msg) {
        String line = new SimpleDateFormat("MM-dd HH:mm:ss", Locale.CHINA).format(new Date()) + "  " + msg;
        String old = sp.getString("log", "");
        String[] lines = old.isEmpty() ? new String[0] : old.split("\n");
        StringBuilder sb = new StringBuilder(line);
        for (int i = 0; i < Math.min(lines.length, 39); i++) { sb.append('\n').append(lines[i]); }
        sp.edit().putString("log", sb.toString()).apply();
    }

    String logs() { return sp.getString("log", "（暂无记录）"); }
}
