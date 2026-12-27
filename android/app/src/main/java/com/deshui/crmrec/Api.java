package com.deshui.crmrec;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.DataOutputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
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
            this.status = status;
            this.json = json;
            this.message = message;
        }

        boolean ok() {
            return status >= 200 && status < 300 && json != null && json.optBoolean("ok", false);
        }
    }

    static String base(String server) {
        String s = server == null ? "" : server.trim();
        if (!s.startsWith("http://") && !s.startsWith("https://")) { s = "https://" + s; }
        while (s.endsWith("/")) { s = s.substring(0, s.length() - 1); }
        return s;
    }

    private static String enc(String v) {
        try { return URLEncoder.encode(v, "UTF-8"); } catch (Exception e) { return v; }
    }

    // ---- 认证与版本 ----
    static Result login(String server, String username, String password) {
        try {
            JSONObject body = new JSONObject();
            body.put("username", username);
            body.put("password", password);
            body.put("client", "android-app");
            return postJson(base(server) + "/api/login", null, body);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    static Result logout(String server, String token) {
        return postJson(base(server) + "/api/logout", token, new JSONObject());
    }

    static Result appVersion(String server) {
        try {
            HttpURLConnection c = openWithMethod(base(server) + "/api/app/version", null, "GET");
            c.setConnectTimeout(10_000);
            c.setReadTimeout(10_000);
            int code = c.getResponseCode();
            InputStream in = code >= 400 ? c.getErrorStream() : c.getInputStream();
            String text = readText(in);
            JSONObject json = null;
            try { json = new JSONObject(text); } catch (Exception ignored) { /* ignore */ }
            return new Result(code, json, code == 200 ? "ok" : "HTTP " + code);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    // ---- 工作台与提醒 ----
    static Result dashboard(String server, String token) {
        return get(base(server) + "/api/dashboard", token);
    }

    static Result reminders(String server, String token) {
        return get(base(server) + "/api/reminders", token);
    }

    // ---- 客户与公海 ----
    static Result listCustomers(String server, String token, String keyword, String scope, int page) {
        StringBuilder qs = new StringBuilder("?page=").append(Math.max(1, page)).append("&per_page=20");
        if (keyword != null && !keyword.trim().isEmpty()) {
            qs.append("&keyword=").append(enc(keyword.trim()));
        }
        if (scope != null && !scope.trim().isEmpty()) {
            qs.append("&scope=").append(enc(scope.trim()));
        }
        return get(base(server) + "/api/customers" + qs, token);
    }

    static Result listCustomers(String server, String token, String keyword, int page) {
        return listCustomers(server, token, keyword, "", page);
    }

    static Result customerDetail(String server, String token, int customerId) {
        return get(base(server) + "/api/customers/" + customerId, token);
    }

    static Result addFollowUp(String server, String token, int customerId, String content, String followType) {
        return addFollowUp(server, token, customerId, content, followType, "", "");
    }

    static Result addFollowUp(String server, String token, int customerId, String content,
                              String followType, String nextFollowAt, String statusAfter) {
        try {
            JSONObject body = new JSONObject();
            body.put("content", content);
            body.put("follow_type", followType == null || followType.isEmpty() ? "电话" : followType);
            if (nextFollowAt != null && !nextFollowAt.isEmpty()) body.put("next_follow_at", nextFollowAt);
            if (statusAfter != null && !statusAfter.isEmpty()) body.put("status_after", statusAfter);
            return postJson(base(server) + "/api/customers/" + customerId + "/followups", token, body);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    static Result changeStatus(String server, String token, int customerId, String status, String remark, String dealAmount) {
        try {
            JSONObject body = new JSONObject();
            body.put("status", status);
            if (remark != null && !remark.isEmpty()) body.put("remark", remark);
            if (dealAmount != null && !dealAmount.trim().isEmpty()) body.put("deal_amount", Double.parseDouble(dealAmount.trim()));
            return postJson(base(server) + "/api/customers/" + customerId + "/status", token, body);
        } catch (Exception e) {
            return new Result(0, null, "参数或网络错误：" + e.getMessage());
        }
    }

    static Result changePriority(String server, String token, int customerId, String priority) {
        try {
            JSONObject body = new JSONObject();
            body.put("priority", priority);
            return postJson(base(server) + "/api/customers/" + customerId + "/priority", token, body);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    static Result claim(String server, String token, int customerId) {
        return postJson(base(server) + "/api/customers/" + customerId + "/claim", token, new JSONObject());
    }

    static Result recycle(String server, String token, int customerId, String reason) {
        try {
            JSONObject body = new JSONObject();
            if (reason != null && !reason.trim().isEmpty()) body.put("reason", reason.trim());
            return postJson(base(server) + "/api/customers/" + customerId + "/recycle", token, body);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    // ---- 录音 ----
    static Result listRecordings(String server, String token, String keyword, int page) {
        StringBuilder qs = new StringBuilder("?page=").append(Math.max(1, page)).append("&per_page=20");
        if (keyword != null && !keyword.trim().isEmpty()) {
            qs.append("&keyword=").append(enc(keyword.trim()));
        }
        return get(base(server) + "/api/recordings" + qs, token);
    }

    static Result recordingDetail(String server, String token, int recordingId) {
        return get(base(server) + "/api/recordings/" + recordingId, token);
    }

    static String audioUrl(String server, String token, int recordingId) {
        return base(server) + "/api/recordings/" + recordingId + "/audio?access_token=" + enc(token);
    }

    static Result upload(String server, String token, File file, Map<String, String> fields) {
        try {
            String boundary = "----crmrec" + UUID.randomUUID().toString().replace("-", "");
            HttpURLConnection c = openWithMethod(base(server) + "/api/recordings", token, "POST");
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

    // ---- 个人中心 ----
    static Result profile(String server, String token) {
        return get(base(server) + "/api/profile", token);
    }

    static Result changePassword(String server, String token, String oldPwd, String newPwd, String confirmPwd) {
        try {
            JSONObject body = new JSONObject();
            body.put("old_password", oldPwd);
            body.put("new_password", newPwd);
            body.put("confirm_password", confirmPwd);
            return postJson(base(server) + "/api/profile/password", token, body);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        }
    }

    // ---- 底层 HTTP ----
    private static Result get(String url, String token) {
        HttpURLConnection c = null;
        try {
            c = openWithMethod(url, token, "GET");
            return read(c);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        } finally {
            if (c != null) c.disconnect();
        }
    }

    private static Result postJson(String url, String token, JSONObject body) {
        HttpURLConnection c = null;
        try {
            byte[] data = body.toString().getBytes(StandardCharsets.UTF_8);
            c = openWithMethod(url, token, "POST");
            c.setRequestProperty("Content-Type", "application/json; charset=UTF-8");
            c.setDoOutput(true);
            try (java.io.OutputStream os = c.getOutputStream()) {
                os.write(data);
            }
            return read(c);
        } catch (Exception e) {
            return new Result(0, null, "网络错误：" + e.getMessage());
        } finally {
            if (c != null) c.disconnect();
        }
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
        String text = readText(in);
        JSONObject json = null;
        try { json = new JSONObject(text); } catch (Exception ignored) { /* 非 JSON */ }
        String msg = json != null ? json.optString("message", "") : "";
        if (msg.isEmpty()) { msg = "HTTP " + code; }
        return new Result(code, json, msg);
    }

    private static String readText(InputStream in) throws Exception {
        if (in == null) return "";
        try (InputStream stream = in; ByteArrayOutputStream bos = new ByteArrayOutputStream()) {
            byte[] buf = new byte[4096];
            int n;
            while ((n = stream.read(buf)) > 0) { bos.write(buf, 0, n); }
            return bos.toString("UTF-8");
        }
    }
}
