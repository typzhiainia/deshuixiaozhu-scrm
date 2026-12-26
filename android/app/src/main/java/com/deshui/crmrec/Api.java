package com.deshui.crmrec;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.DataOutputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Map;
import java.util.UUID;

/** 与服务端 /api 交互（无第三方依赖） */
final class Api {
    static final class Result {
        final int status;
        final JSONObject json;
        final String message;
        Result(int status, JSONObject json, String message) {
            this.status = status; this.json = json; this.message = message;
        }
        boolean ok() { return status >= 200 && status < 300 && json != null && json.optBoolean("ok", false); }
    }

    private static String base(String server) {
        String s = server.trim();
        if (!s.startsWith("http://") && !s.startsWith("https://")) { s = "https://" + s; }
        while (s.endsWith("/")) { s = s.substring(0, s.length() - 1); }
        return s;
    }

    static Result login(String server, String username, String password) {
        try {
            JSONObject body = new JSONObject();
            body.put("username", username);
            body.put("password", password);
            body.put("client", "android-recorder");
            byte[] data = body.toString().getBytes(StandardCharsets.UTF_8);

            HttpURLConnection c = open(base(server) + "/api/login", null);
            c.setRequestProperty("Content-Type", "application/json; charset=UTF-8");
            c.setDoOutput(true);
            c.getOutputStream().write(data);
            return read(c);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    static Result upload(String server, String token, File file, Map<String, String> fields) {
        try {
            String boundary = "----crmrec" + UUID.randomUUID().toString().replace("-", "");
            HttpURLConnection c = open(base(server) + "/api/recordings", token);
            c.setRequestProperty("Content-Type", "multipart/form-data; boundary=" + boundary);
            c.setDoOutput(true);
            c.setChunkedStreamingMode(64 * 1024);
            c.setReadTimeout(120_000);

            try (DataOutputStream out = new DataOutputStream(c.getOutputStream())) {
                for (Map.Entry<String, String> e : fields.entrySet()) {
                    if (e.getValue() == null || e.getValue().isEmpty()) { continue; }
                    out.writeBytes("--" + boundary + "\r\n");
                    out.write(("Content-Disposition: form-data; name=\"" + e.getKey() + "\"\r\n\r\n")
                            .getBytes(StandardCharsets.UTF_8));
                    out.write(e.getValue().getBytes(StandardCharsets.UTF_8));
                    out.writeBytes("\r\n");
                }
                out.writeBytes("--" + boundary + "\r\n");
                // 服务端按文件名后缀判断格式；用 URL 安全的名字避免中文文件名编码问题
                String ext = file.getName().contains(".")
                        ? file.getName().substring(file.getName().lastIndexOf('.')) : "";
                out.write(("Content-Disposition: form-data; name=\"file\"; filename=\"rec" + ext + "\"\r\n"
                        + "Content-Type: application/octet-stream\r\n\r\n").getBytes(StandardCharsets.UTF_8));
                try (InputStream in = new FileInputStream(file)) {
                    byte[] buf = new byte[64 * 1024];
                    int n;
                    while ((n = in.read(buf)) > 0) { out.write(buf, 0, n); }
                }
                out.writeBytes("\r\n--" + boundary + "--\r\n");
            }
            return read(c);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    static Result listCustomers(String server, String token, String keyword, int page) {
        try {
            StringBuilder qs = new StringBuilder("?page=").append(Math.max(1, page)).append("&per_page=20");
            if (keyword != null && !keyword.trim().isEmpty()) {
                qs.append("&keyword=").append(java.net.URLEncoder.encode(keyword.trim(), "UTF-8"));
            }
            HttpURLConnection c = openWithMethod(base(server) + "/api/customers" + qs, token, "GET");
            return read(c);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    static Result addFollowUp(String server, String token, int customerId, String content, String followType) {
        try {
            JSONObject body = new JSONObject();
            body.put("content", content);
            body.put("follow_type", followType == null || followType.isEmpty() ? "电话" : followType);
            byte[] data = body.toString().getBytes(StandardCharsets.UTF_8);

            HttpURLConnection c = openWithMethod(base(server) + "/api/customers/" + customerId + "/followups", token, "POST");
            c.setRequestProperty("Content-Type", "application/json; charset=UTF-8");
            c.setDoOutput(true);
            c.getOutputStream().write(data);
            return read(c);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    private static HttpURLConnection open(String url, String token) throws Exception {
        return openWithMethod(url, token, "POST");
    }

    private static HttpURLConnection openWithMethod(String url, String token, String method) throws Exception {
        HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
        c.setRequestMethod(method);
        c.setConnectTimeout(15_000);
        c.setReadTimeout(30_000);
        c.setRequestProperty("Accept", "application/json");
        if (token != null && !token.isEmpty()) { c.setRequestProperty("X-Api-Token", token); }
        return c;
    }

    private static Result read(HttpURLConnection c) throws Exception {
        int code = c.getResponseCode();
        InputStream in = code >= 400 ? c.getErrorStream() : c.getInputStream();
        String text = "";
        if (in != null) {
            ByteArrayOutputStream bos = new ByteArrayOutputStream();
            byte[] buf = new byte[4096];
            int n;
            while ((n = in.read(buf)) > 0) { bos.write(buf, 0, n); }
            text = bos.toString("UTF-8");
        }
        JSONObject json = null;
        try { json = new JSONObject(text); } catch (Exception ignored) { /* 非 JSON */ }
        String msg = json != null ? json.optString("message", "") : "";
        if (msg.isEmpty()) { msg = "HTTP " + code; }
        return new Result(code, json, msg);
    }
}
