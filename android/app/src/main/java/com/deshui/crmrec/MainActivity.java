package com.deshui.crmrec;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.provider.Settings;
import android.text.InputType;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

/** 单页配置界面：服务器 / 登录 / 权限 / 开关 / 日志（纯代码布局，无资源依赖） */
public class MainActivity extends Activity {
    private Store store;
    private EditText etServer, etDir, etUser, etPass;
    private TextView tvStatus, tvLog;
    private Button btnToggle;

    @Override protected void onCreate(Bundle b) {
        super.onCreate(b);
        store = new Store(this);

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        int p = dp(16);
        root.setPadding(p, p, p, p);

        tvStatus = text("", 15);
        root.addView(tvStatus);

        etServer = edit("服务器地址，如 http://crm.example.com", store.server());
        etDir = edit("录音目录", store.dir());
        etUser = edit("账号", store.user());
        etPass = edit("密码", "");
        etPass.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        root.addView(etServer);
        root.addView(etDir);
        root.addView(etUser);
        root.addView(etPass);

        root.addView(button("登录", v -> doLogin()));
        root.addView(button("授予「所有文件访问」权限", v -> askStorage()));
        btnToggle = button("", v -> toggle());
        root.addView(btnToggle);
        root.addView(button("刷新日志", v -> refresh()));

        tvLog = text("", 12);
        root.addView(tvLog);

        ScrollView sv = new ScrollView(this);
        sv.addView(root);
        setContentView(sv);

        if (Build.VERSION.SDK_INT >= 33) {
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, 1);
        }
    }

    @Override protected void onResume() {
        super.onResume();
        refresh();
    }

    private void refresh() {
        boolean login = !store.token().isEmpty();
        boolean files = hasStorage();
        tvStatus.setText("登录状态：" + (login ? "已登录（" + store.user() + "）" : "未登录")
                + "\n文件权限：" + (files ? "已授予" : "未授予")
                + "\n同步：" + (store.enabled() ? "运行中" : "已关闭")
                + "\n\n提示：请先在小米「设置 → 通话 → 通话录音」中开启自动录音；"
                + "并在系统里允许本 App 自启动、后台无限制。");
        btnToggle.setText(store.enabled() ? "停止同步" : "开始同步");
        tvLog.setText("运行日志\n" + store.logs());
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

    private TextView text(String s, int sp) {
        TextView t = new TextView(this);
        t.setText(s);
        t.setTextSize(sp);
        t.setPadding(0, dp(8), 0, dp(8));
        return t;
    }

    private EditText edit(String hint, String value) {
        EditText e = new EditText(this);
        e.setHint(hint);
        e.setText(value);
        e.setSingleLine(true);
        return e;
    }

    private Button button(String label, View.OnClickListener l) {
        Button bt = new Button(this);
        bt.setText(label);
        bt.setOnClickListener(l);
        return bt;
    }

    private void toast(String s) { Toast.makeText(this, s, Toast.LENGTH_SHORT).show(); }

    private int dp(int v) { return (int) (v * getResources().getDisplayMetrics().density); }
}
