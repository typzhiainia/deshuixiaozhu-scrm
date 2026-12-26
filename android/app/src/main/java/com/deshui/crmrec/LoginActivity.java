package com.deshui.crmrec;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.pm.PackageInfo;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.text.InputType;
import android.view.Gravity;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONObject;

/** 登录页：仅保存 API Token，不持久化保存密码 */
public class LoginActivity extends Activity {
    private Store store;
    private EditText etServer, etDir, etUser, etPass;
    private Button btnLogin;

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        store = new Store(this);

        ScrollView sv = new ScrollView(this);
        sv.setBackgroundColor(Ui.BG);

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(Ui.dp(this, 20), Ui.dp(this, 36), Ui.dp(this, 20), Ui.dp(this, 24));

        // 顶部品牌
        LinearLayout brandBox = new LinearLayout(this);
        brandBox.setOrientation(LinearLayout.VERTICAL);
        brandBox.setGravity(Gravity.CENTER_HORIZONTAL);
        brandBox.setPadding(0, 0, 0, Ui.dp(this, 22));

        TextView icon = Ui.title(this, "客", 24);
        icon.setTextColor(Color.WHITE);
        icon.setGravity(Gravity.CENTER);
        icon.setBackground(Ui.roundRect(this, Ui.PRIMARY, 16, Ui.PRIMARY, 0));
        LinearLayout.LayoutParams icLp = new LinearLayout.LayoutParams(Ui.dp(this, 56), Ui.dp(this, 56));
        icLp.bottomMargin = Ui.dp(this, 10);
        brandBox.addView(icon, icLp);

        TextView title = Ui.title(this, "客户管理系统", 22);
        brandBox.addView(title);
        TextView sub = Ui.text(this, "移动端跟进与通话录音同步 · v" + localVersionName(), 13, Ui.TEXT_SUB);
        sub.setPadding(0, Ui.dp(this, 4), 0, 0);
        brandBox.addView(sub);
        root.addView(brandBox);

        // 登录卡片
        LinearLayout card = Ui.card(this);
        card.setPadding(Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 16), Ui.dp(this, 18));

        card.addView(Ui.text(this, "服务器地址", 12, Ui.TEXT_SUB));
        etServer = Ui.edit(this, "如 https://crm.example.com", store.server());
        card.addView(etServer, Ui.fieldLp(this));

        TextView lblDir = Ui.text(this, "通话录音目录（登录后可随时切换品牌预设）", 12, Ui.TEXT_SUB);
        lblDir.setPadding(0, Ui.dp(this, 10), 0, 0);
        card.addView(lblDir);

        LinearLayout dirRow = new LinearLayout(this);
        dirRow.setOrientation(LinearLayout.HORIZONTAL);
        dirRow.setGravity(Gravity.CENTER_VERTICAL);
        etDir = Ui.edit(this, "录音目录路径", store.dir());
        LinearLayout.LayoutParams dlp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
        dlp.rightMargin = Ui.dp(this, 8);
        dirRow.addView(etDir, dlp);
        Button btnPreset = Ui.outlineBtn(this, "预设", v -> Ui.showDirPresetDialog(this, etDir));
        dirRow.addView(btnPreset);
        card.addView(dirRow, Ui.fieldLp(this));

        TextView lblUser = Ui.text(this, "账号", 12, Ui.TEXT_SUB);
        lblUser.setPadding(0, Ui.dp(this, 10), 0, 0);
        card.addView(lblUser);
        etUser = Ui.edit(this, "请输入网页版账号", store.user());
        card.addView(etUser, Ui.fieldLp(this));

        TextView lblPass = Ui.text(this, "密码", 12, Ui.TEXT_SUB);
        lblPass.setPadding(0, Ui.dp(this, 10), 0, 0);
        card.addView(lblPass);
        etPass = Ui.edit(this, "请输入密码（仅用于换取 Token，不本地保存）", "");
        etPass.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        card.addView(etPass, Ui.fieldLp(this));

        btnLogin = Ui.primaryBtn(this, "登录", v -> doLogin());
        LinearLayout.LayoutParams lbp = Ui.btnLp(this);
        lbp.topMargin = Ui.dp(this, 16);
        card.addView(btnLogin, lbp);

        Button btnCheck = Ui.outlineBtn(this, "检查 App 更新", v -> checkUpdate());
        card.addView(btnCheck, Ui.btnLp(this));

        root.addView(card, Ui.cardLp(this));

        TextView foot = Ui.text(this, "安全提示：App 仅存储登录 Token，不保存明文密码。", 12, Ui.TEXT_MUTED);
        foot.setGravity(Gravity.CENTER);
        foot.setPadding(0, Ui.dp(this, 6), 0, 0);
        root.addView(foot);

        sv.addView(root);
        setContentView(sv);
    }

    private void doLogin() {
        final String server = etServer.getText().toString().trim();
        final String dir = etDir.getText().toString().trim();
        final String user = etUser.getText().toString().trim();
        final String pass = etPass.getText().toString();
        if (server.isEmpty() || user.isEmpty() || pass.isEmpty()) {
            Ui.toast(this, "请填写服务器地址、账号和密码");
            return;
        }
        store.saveServer(server, dir);
        btnLogin.setEnabled(false);
        btnLogin.setText("登录中…");
        new Thread(() -> {
            Api.Result r = Api.login(server, user, pass);
            runOnUiThread(() -> {
                btnLogin.setEnabled(true);
                btnLogin.setText("登录");
                if (r.ok()) {
                    String token = r.json.optString("token", "");
                    if (token.isEmpty()) {
                        Ui.toast(this, "服务器未返回 Token");
                        return;
                    }
                    store.saveLogin(token, user);
                    JSONObject u = r.json.optJSONObject("user");
                    if (u != null) {
                        store.saveProfile(
                                u.optString("real_name", user),
                                u.optString("role_name", ""),
                                u.optString("department_name", u.optString("department", ""))
                        );
                    }
                    store.log("登录成功：" + user);
                    Ui.toast(this, "登录成功");
                    Intent i = new Intent(this, MainActivity.class);
                    i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
                    startActivity(i);
                    finish();
                } else {
                    Ui.toast(this, "登录失败：" + r.message);
                }
            });
        }).start();
    }

    private void checkUpdate() {
        String server = etServer.getText().toString().trim();
        if (server.isEmpty()) server = store.server();
        if (server.isEmpty()) {
            Ui.toast(this, "请先填写服务器地址");
            return;
        }
        final String s = server;
        Ui.toast(this, "正在检查更新…");
        new Thread(() -> {
            Api.Result r = Api.appVersion(s);
            runOnUiThread(() -> {
                if (r.json == null || r.status != 200) {
                    Ui.toast(this, "检查更新失败：" + r.message);
                    return;
                }
                int remoteCode = r.json.optInt("version_code", 1);
                String remoteName = r.json.optString("version_name", localVersionName());
                String apkUrl = r.json.optString("apk_url", "");
                String notes = r.json.optString("notes", "");
                if (remoteCode > localVersionCode() && !apkUrl.isEmpty()) {
                    new AlertDialog.Builder(this)
                            .setTitle("发现新版本 v" + remoteName)
                            .setMessage(notes.isEmpty() ? "点击立即更新将下载并覆盖安装。" : notes)
                            .setPositiveButton("立即更新", (d, w) -> {
                                try {
                                    startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(apkUrl)));
                                } catch (Exception e) {
                                    Ui.toast(this, "无法打开下载地址：" + e.getMessage());
                                }
                            })
                            .setNegativeButton("稍后", null)
                            .show();
                } else {
                    Ui.toast(this, "当前已是最新版本 v" + localVersionName());
                }
            });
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
}
