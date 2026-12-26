package com.deshui.crmrec;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.pm.PackageInfo;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.provider.Settings;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/** 客户管理系统 · 录音同步 App 主界面（原生卡片式布局 + 在线检查更新，零第三方依赖） */
public class MainActivity extends Activity {
    private static final int PRIMARY = Color.parseColor("#2563EB");
    private static final int BG = Color.parseColor("#F3F6FB");
    private static final int TEXT_MAIN = Color.parseColor("#0F172A");
    private static final int TEXT_SUB = Color.parseColor("#64748B");
    private static final int BORDER = Color.parseColor("#E2E8F0");

    private Store store;
    private EditText etServer, etDir, etUser, etPass;
    private TextView tvStatus, tvLog, tvVersion;
    private Button btnToggle;

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        store = new Store(this);

        ScrollView sv = new ScrollView(this);
        sv.setBackgroundColor(BG);

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(16), dp(16), dp(16), dp(24));

        // 顶部品牌区
        LinearLayout header = new LinearLayout(this);
        header.setOrientation(LinearLayout.HORIZONTAL);
        header.setGravity(Gravity.CENTER_VERTICAL);
        header.setPadding(dp(4), dp(4), dp(4), dp(14));

        TextView brand = new TextView(this);
        brand.setText("客户管理系统 · 录音同步");
        brand.setTextSize(19);
        brand.setTextColor(TEXT_MAIN);
        brand.setTypeface(Typeface.DEFAULT_BOLD);
        LinearLayout.LayoutParams bp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
        header.addView(brand, bp);

        tvVersion = new TextView(this);
        tvVersion.setText("v" + localVersionName());
        tvVersion.setTextSize(12);
        tvVersion.setTextColor(PRIMARY);
        tvVersion.setPadding(dp(10), dp(4), dp(10), dp(4));
        tvVersion.setBackground(roundRect(Color.parseColor("#EFF6FF"), 999, Color.parseColor("#BFDBFE"), 1));
        header.addView(tvVersion);
        root.addView(header);

        // 状态卡片
        LinearLayout statusCard = card();
        statusCard.addView(cardTitle("运行状态"));
        tvStatus = text("", 14, TEXT_MAIN);
        tvStatus.setLineSpacing(dp(4), 1f);
        statusCard.addView(tvStatus);
        TextView tip = text("提示：请先在手机「设置 → 通话 → 通话录音」中开启自动录音，并允许本 App 自启动与后台无限制运行。", 12, TEXT_SUB);
        tip.setPadding(0, dp(8), 0, 0);
        statusCard.addView(tip);
        root.addView(statusCard, cardLp());

        // 账号与服务器配置卡片
        LinearLayout cfgCard = card();
        cfgCard.addView(cardTitle("服务器与账号"));
        etServer = edit("服务器地址，如 https://crm.example.com", store.server());
        etDir = edit("录音目录", store.dir());
        etUser = edit("账号", store.user());
        etPass = edit("密码", "");
        etPass.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        cfgCard.addView(etServer, fieldLp());
        cfgCard.addView(etDir, fieldLp());
        cfgCard.addView(etUser, fieldLp());
        cfgCard.addView(etPass, fieldLp());
        cfgCard.addView(primaryButton("登录并保存配置", v -> doLogin()), btnLp());
        root.addView(cfgCard, cardLp());

        // 同步与更新操作卡片
        LinearLayout actCard = card();
        actCard.addView(cardTitle("同步与客户"));
        actCard.addView(primaryButton("客户列表 / 跟进线索", v -> {
            if (store.token().isEmpty()) {
                toast("请先登录");
                return;
            }
            startActivity(new Intent(this, CustomersActivity.class));
        }), btnLp());
        btnToggle = outlineButton("开始同步", v -> toggle());
        actCard.addView(btnToggle, btnLp());
        actCard.addView(outlineButton("授予「所有文件访问」权限", v -> askStorage()), btnLp());
        actCard.addView(outlineButton("检查 App 更新", v -> checkUpdate()), btnLp());
        root.addView(actCard, cardLp());

        // 运行日志卡片
        LinearLayout logCard = card();
        LinearLayout logHead = new LinearLayout(this);
        logHead.setOrientation(LinearLayout.HORIZONTAL);
        logHead.setGravity(Gravity.CENTER_VERTICAL);
        TextView lt = cardTitle("运行日志");
        logHead.addView(lt, new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f));
        Button btnRefresh = outlineButton("刷新", v -> refresh());
        btnRefresh.setPadding(dp(12), dp(4), dp(12), dp(4));
        btnRefresh.setTextSize(12);
        logHead.addView(btnRefresh);
        logCard.addView(logHead);

        tvLog = text("", 12, Color.parseColor("#334155"));
        tvLog.setTypeface(Typeface.MONOSPACE);
        tvLog.setPadding(dp(10), dp(10), dp(10), dp(10));
        tvLog.setBackground(roundRect(Color.parseColor("#F8FAFC"), 8, BORDER, 1));
        LinearLayout.LayoutParams logLp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        logLp.topMargin = dp(8);
        logCard.addView(tvLog, logLp);
        root.addView(logCard, cardLp());

        sv.addView(root);
        setContentView(sv);

        if (Build.VERSION.SDK_INT >= 33) {
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, 1);
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        refresh();
    }

    private void refresh() {
        boolean login = !store.token().isEmpty();
        boolean files = hasStorage();
        tvStatus.setText("登录状态：" + (login ? "已登录（" + store.user() + "）" : "未登录")
                + "\n文件权限：" + (files ? "已授予" : "未授予")
                + "\n同步服务：" + (store.enabled() ? "运行中" : "已关闭"));
        btnToggle.setText(store.enabled() ? "停止同步" : "开始同步");
        String logs = store.logs();
        tvLog.setText(logs == null || logs.isEmpty() ? "暂无运行日志" : logs);
    }

    private void doLogin() {
        final String server = etServer.getText().toString().trim();
        final String dir = etDir.getText().toString().trim();
        final String user = etUser.getText().toString().trim();
        final String pass = etPass.getText().toString();
        if (server.isEmpty() || user.isEmpty() || pass.isEmpty()) {
            toast("请填写服务器地址、账号和密码");
            return;
        }
        store.saveServer(server, dir.isEmpty() ? Store.DEFAULT_DIR : dir);
        toast("登录中…");
        new Thread(() -> {
            Api.Result r = Api.login(server, user, pass);
            runOnUiThread(() -> {
                if (r.ok()) {
                    store.saveLogin(r.json.optString("token"), user);
                    store.log("登录成功：" + user);
                    toast("登录成功");
                } else {
                    toast("登录失败：" + r.message);
                }
                refresh();
            });
        }).start();
    }

    private void checkUpdate() {
        String server = etServer.getText().toString().trim();
        if (server.isEmpty()) {
            server = store.server();
        }
        if (server.isEmpty()) {
            toast("请先填写服务器地址");
            return;
        }
        String baseUrl = server.endsWith("/") ? server.substring(0, server.length() - 1) : server;
        if (!baseUrl.startsWith("http://") && !baseUrl.startsWith("https://")) {
            baseUrl = "https://" + baseUrl;
        }
        final String base = baseUrl;
        toast("正在检查更新…");
        new Thread(() -> {
            HttpURLConnection conn = null;
            try {
                URL url = new URL(base + "/api/app/version");
                conn = (HttpURLConnection) url.openConnection();
                conn.setRequestMethod("GET");
                conn.setConnectTimeout(10000);
                conn.setReadTimeout(10000);
                int code = conn.getResponseCode();
                if (code != 200) {
                    throw new Exception("HTTP " + code);
                }
                InputStream is = conn.getInputStream();
                ByteArrayOutputStream bos = new ByteArrayOutputStream();
                byte[] buf = new byte[4096];
                int n;
                while ((n = is.read(buf)) > 0) {
                    bos.write(buf, 0, n);
                }
                JSONObject json = new JSONObject(new String(bos.toByteArray(), StandardCharsets.UTF_8));
                int remoteCode = json.optInt("version_code", 1);
                String remoteName = json.optString("version_name", localVersionName());
                String apkUrl = json.optString("apk_url", "");
                String notes = json.optString("notes", "");
                int curCode = localVersionCode();

                runOnUiThread(() -> {
                    if (remoteCode > curCode && !apkUrl.isEmpty()) {
                        String msg = "发现新版本 v" + remoteName + "\n" + (notes.isEmpty() ? "点击立即更新将下载安装包并覆盖升级（保留登录与配置）。" : notes);
                        new AlertDialog.Builder(this)
                                .setTitle("发现 App 新版本")
                                .setMessage(msg)
                                .setPositiveButton("立即更新", (d, w) -> {
                                    try {
                                        startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(apkUrl)));
                                    } catch (Exception e) {
                                        toast("无法打开下载地址：" + e.getMessage());
                                    }
                                })
                                .setNegativeButton("稍后", null)
                                .show();
                    } else if (remoteCode > curCode) {
                        toast("检测到新版本 v" + remoteName + "，但服务器尚未配置 APK 下载地址");
                    } else {
                        toast("当前已是最新版本 v" + localVersionName());
                    }
                });
            } catch (Exception e) {
                runOnUiThread(() -> toast("检查更新失败：" + e.getMessage()));
            } finally {
                if (conn != null) conn.disconnect();
            }
        }).start();
    }

    private int localVersionCode() {
        try {
            PackageInfo pi = getPackageManager().getPackageInfo(getPackageName(), 0);
            return Build.VERSION.SDK_INT >= 28 ? (int) pi.getLongVersionCode() : pi.versionCode;
        } catch (Exception e) {
            return 1;
        }
    }

    private String localVersionName() {
        try {
            PackageInfo pi = getPackageManager().getPackageInfo(getPackageName(), 0);
            return pi.versionName == null ? "1.0.0" : pi.versionName;
        } catch (Exception e) {
            return "1.0.0";
        }
    }

    private void askStorage() {
        if (Build.VERSION.SDK_INT >= 30) {
            try {
                startActivity(new Intent(Settings.ACTION_MANAGE_APP_ALL_FILES_ACCESS_PERMISSION,
                        Uri.parse("package:" + getPackageName())));
            } catch (Exception e) {
                startActivity(new Intent(Settings.ACTION_MANAGE_ALL_FILES_ACCESS_PERMISSION));
            }
        } else {
            requestPermissions(new String[]{Manifest.permission.READ_EXTERNAL_STORAGE}, 2);
        }
    }

    private boolean hasStorage() {
        if (Build.VERSION.SDK_INT >= 30) { return Environment.isExternalStorageManager(); }
        return checkSelfPermission(Manifest.permission.READ_EXTERNAL_STORAGE)
                == android.content.pm.PackageManager.PERMISSION_GRANTED;
    }

    private void toggle() {
        if (store.enabled()) {
            store.setEnabled(false);
            UploadService.stop(this);
            store.log("已停止同步");
        } else {
            if (store.token().isEmpty()) { toast("请先登录"); return; }
            if (!hasStorage()) { toast("请先授予文件访问权限"); return; }
            store.saveServer(etServer.getText().toString().trim(),
                    etDir.getText().toString().trim().isEmpty() ? Store.DEFAULT_DIR : etDir.getText().toString().trim());
            store.setEnabled(true);
            UploadService.start(this);
        }
        refresh();
    }

    private LinearLayout card() {
        LinearLayout c = new LinearLayout(this);
        c.setOrientation(LinearLayout.VERTICAL);
        c.setPadding(dp(16), dp(14), dp(16), dp(16));
        c.setBackground(roundRect(Color.WHITE, 12, BORDER, 1));
        return c;
    }

    private LinearLayout.LayoutParams cardLp() {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        lp.bottomMargin = dp(12);
        return lp;
    }

    private LinearLayout.LayoutParams fieldLp() {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(8);
        return lp;
    }

    private LinearLayout.LayoutParams btnLp() {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(10);
        return lp;
    }

    private TextView cardTitle(String s) {
        TextView t = new TextView(this);
        t.setText(s);
        t.setTextSize(15);
        t.setTextColor(TEXT_MAIN);
        t.setTypeface(Typeface.DEFAULT_BOLD);
        t.setPadding(0, 0, 0, dp(4));
        return t;
    }

    private TextView text(String s, int sp, int color) {
        TextView t = new TextView(this);
        t.setText(s);
        t.setTextSize(sp);
        t.setTextColor(color);
        return t;
    }

    private EditText edit(String hint, String value) {
        EditText e = new EditText(this);
        e.setHint(hint);
        e.setText(value);
        e.setSingleLine(true);
        e.setTextSize(14);
        e.setTextColor(TEXT_MAIN);
        e.setHintTextColor(Color.parseColor("#94A3B8"));
        e.setPadding(dp(12), dp(10), dp(12), dp(10));
        e.setBackground(roundRect(Color.parseColor("#F8FAFC"), 8, BORDER, 1));
        return e;
    }

    private Button primaryButton(String label, View.OnClickListener l) {
        Button bt = new Button(this);
        bt.setText(label);
        bt.setAllCaps(false);
        bt.setTextColor(Color.WHITE);
        bt.setTextSize(14);
        bt.setBackground(roundRect(PRIMARY, 8, PRIMARY, 0));
        bt.setOnClickListener(l);
        return bt;
    }

    private Button outlineButton(String label, View.OnClickListener l) {
        Button bt = new Button(this);
        bt.setText(label);
        bt.setAllCaps(false);
        bt.setTextColor(TEXT_MAIN);
        bt.setTextSize(14);
        bt.setBackground(roundRect(Color.WHITE, 8, BORDER, 1));
        bt.setOnClickListener(l);
        return bt;
    }

    private GradientDrawable roundRect(int fill, int radiusDp, int strokeColor, int strokeDp) {
        GradientDrawable d = new GradientDrawable();
        d.setColor(fill);
        d.setCornerRadius(dp(radiusDp));
        if (strokeDp > 0) {
            d.setStroke(dp(strokeDp), strokeColor);
        }
        return d;
    }

    private void toast(String s) {
        Toast.makeText(this, s, Toast.LENGTH_SHORT).show();
    }

    private int dp(int v) {
        return (int) (v * getResources().getDisplayMetrics().density);
    }
}
