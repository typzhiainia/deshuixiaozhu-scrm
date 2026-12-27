package com.deshui.crmrec;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Locale;

/**
 * 共享 UI 工具与设计令牌（零第三方依赖，统一视觉风格）
 */
final class Ui {
    static final int PRIMARY      = Color.parseColor("#2563EB");
    static final int PRIMARY_SOFT = Color.parseColor("#EFF6FF");
    static final int PRIMARY_LINE = Color.parseColor("#BFDBFE");
    static final int BG           = Color.parseColor("#F3F6FB");
    static final int CARD         = Color.WHITE;
    static final int TEXT_MAIN    = Color.parseColor("#0F172A");
    static final int TEXT_SUB     = Color.parseColor("#475569");
    static final int TEXT_MUTED   = Color.parseColor("#94A3B8");
    static final int BORDER       = Color.parseColor("#E2E8F0");
    static final int SURFACE      = Color.parseColor("#F8FAFC");
    static final int SUCCESS      = Color.parseColor("#059669");
    static final int SUCCESS_SOFT = Color.parseColor("#ECFDF5");
    static final int WARNING      = Color.parseColor("#D97706");
    static final int WARNING_SOFT = Color.parseColor("#FFFBEB");
    static final int DANGER       = Color.parseColor("#DC2626");
    static final int DANGER_SOFT  = Color.parseColor("#FEF2F2");

    static final String[] QUICK_PHRASES = {
            "电话未接通", "已加微信", "已发产品资料",
            "客户再考虑", "约下次跟进", "意向明确"
    };

    static final String[] FOLLOW_TYPES = {"电话", "微信", "面谈", "短信", "其他"};

    /** 常见品牌手机通话录音目录预设：[显示名称, 路径] */
    static final String[][] DIR_PRESETS = {
            {"小米 / Redmi (MIUI)", "/storage/emulated/0/MIUI/sound_recorder/call_rec"},
            {"华为 / 荣耀 (EMUI/MagicOS)", "/storage/emulated/0/Sounds/CallRecord"},
            {"OPPO / 一加 / realme", "/storage/emulated/0/Music/Recordings/Call Recordings"},
            {"vivo / iQOO", "/storage/emulated/0/Record/Call"},
            {"三星 (Samsung)", "/storage/emulated/0/Recordings/Call"},
            {"通用 Android", "/storage/emulated/0/Recordings"},
    };

    private Ui() {}

    static int dp(Context ctx, int v) {
        return Math.round(v * ctx.getResources().getDisplayMetrics().density);
    }

    static GradientDrawable roundRect(Context ctx, int fill, int radiusDp, int strokeColor, int strokeDp) {
        GradientDrawable d = new GradientDrawable();
        d.setColor(fill);
        d.setCornerRadius(dp(ctx, radiusDp));
        if (strokeDp > 0) {
            d.setStroke(dp(ctx, strokeDp), strokeColor);
        }
        return d;
    }

    static LinearLayout card(Context ctx) {
        LinearLayout c = new LinearLayout(ctx);
        c.setOrientation(LinearLayout.VERTICAL);
        c.setPadding(dp(ctx, 14), dp(ctx, 13), dp(ctx, 14), dp(ctx, 14));
        c.setBackground(roundRect(ctx, CARD, 12, BORDER, 1));
        return c;
    }

    static LinearLayout.LayoutParams cardLp(Context ctx) {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        lp.bottomMargin = dp(ctx, 10);
        return lp;
    }

    static LinearLayout.LayoutParams fieldLp(Context ctx) {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(ctx, 8);
        return lp;
    }

    static LinearLayout.LayoutParams btnLp(Context ctx) {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(ctx, 10);
        return lp;
    }

    static LinearLayout.LayoutParams matchWrap() {
        return new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
    }

    static LinearLayout.LayoutParams weight1() {
        return new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
    }

    static TextView text(Context ctx, String s, int sp, int color) {
        TextView t = new TextView(ctx);
        t.setText(s);
        t.setTextSize(sp);
        t.setTextColor(color);
        return t;
    }

    static TextView title(Context ctx, String s, int sp) {
        TextView t = text(ctx, s, sp, TEXT_MAIN);
        t.setTypeface(Typeface.DEFAULT_BOLD);
        return t;
    }

    static TextView cardTitle(Context ctx, String s) {
        TextView t = title(ctx, s, 15);
        t.setPadding(0, 0, 0, dp(ctx, 4));
        return t;
    }

    static TextView badge(Context ctx, String label, int textColor, int bgColor, int strokeColor) {
        TextView b = new TextView(ctx);
        b.setText(label);
        b.setTextSize(11);
        b.setTextColor(textColor);
        b.setPadding(dp(ctx, 8), dp(ctx, 2), dp(ctx, 8), dp(ctx, 2));
        b.setBackground(roundRect(ctx, bgColor, 999, strokeColor, strokeColor == 0 ? 0 : 1));
        return b;
    }

    static TextView statusBadge(Context ctx, String status, String label) {
        if ("deal".equals(status) || "completed".equals(status)) {
            return badge(ctx, label, SUCCESS, SUCCESS_SOFT, Color.parseColor("#A7F3D0"));
        }
        if ("lost".equals(status) || "invalid".equals(status) || "failed".equals(status)) {
            return badge(ctx, label, DANGER, DANGER_SOFT, Color.parseColor("#FECACA"));
        }
        if ("intent".equals(status) || "pending".equals(status) || "processing".equals(status)) {
            return badge(ctx, label, WARNING, WARNING_SOFT, Color.parseColor("#FDE68A"));
        }
        if ("pool".equals(status)) {
            return badge(ctx, label, TEXT_SUB, SURFACE, BORDER);
        }
        return badge(ctx, label, PRIMARY, PRIMARY_SOFT, PRIMARY_LINE);
    }

    static TextView priorityBadge(Context ctx, String priority, String label) {
        if ("urgent".equals(priority)) {
            return badge(ctx, label, DANGER, DANGER_SOFT, Color.parseColor("#FECACA"));
        }
        if ("high".equals(priority)) {
            return badge(ctx, label, WARNING, WARNING_SOFT, Color.parseColor("#FDE68A"));
        }
        return badge(ctx, label, TEXT_SUB, SURFACE, BORDER);
    }

    static EditText edit(Context ctx, String hint, String value) {
        EditText e = new EditText(ctx);
        e.setHint(hint);
        e.setText(value == null ? "" : value);
        e.setSingleLine(true);
        e.setTextSize(14);
        e.setTextColor(TEXT_MAIN);
        e.setHintTextColor(TEXT_MUTED);
        e.setPadding(dp(ctx, 12), dp(ctx, 10), dp(ctx, 12), dp(ctx, 10));
        e.setBackground(roundRect(ctx, SURFACE, 8, BORDER, 1));
        return e;
    }

    static Button primaryBtn(Context ctx, String label, View.OnClickListener l) {
        Button bt = new Button(ctx);
        bt.setText(label);
        bt.setAllCaps(false);
        bt.setTextColor(Color.WHITE);
        bt.setTextSize(14);
        bt.setMinHeight(dp(ctx, 40));
        bt.setPadding(dp(ctx, 14), dp(ctx, 8), dp(ctx, 14), dp(ctx, 8));
        bt.setBackground(roundRect(ctx, PRIMARY, 8, PRIMARY, 0));
        bt.setOnClickListener(l);
        return bt;
    }

    static Button outlineBtn(Context ctx, String label, View.OnClickListener l) {
        Button bt = new Button(ctx);
        bt.setText(label);
        bt.setAllCaps(false);
        bt.setTextColor(TEXT_MAIN);
        bt.setTextSize(13);
        bt.setMinHeight(dp(ctx, 38));
        bt.setPadding(dp(ctx, 12), dp(ctx, 7), dp(ctx, 12), dp(ctx, 7));
        bt.setBackground(roundRect(ctx, CARD, 8, BORDER, 1));
        bt.setOnClickListener(l);
        return bt;
    }

    static Button dangerBtn(Context ctx, String label, View.OnClickListener l) {
        Button bt = new Button(ctx);
        bt.setText(label);
        bt.setAllCaps(false);
        bt.setTextColor(DANGER);
        bt.setTextSize(13);
        bt.setMinHeight(dp(ctx, 38));
        bt.setPadding(dp(ctx, 12), dp(ctx, 7), dp(ctx, 12), dp(ctx, 7));
        bt.setBackground(roundRect(ctx, DANGER_SOFT, 8, Color.parseColor("#FECACA"), 1));
        bt.setOnClickListener(l);
        return bt;
    }

    static View divider(Context ctx) {
        View v = new View(ctx);
        v.setBackgroundColor(BORDER);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, Math.max(1, dp(ctx, 1)));
        lp.topMargin = dp(ctx, 8);
        lp.bottomMargin = dp(ctx, 8);
        v.setLayoutParams(lp);
        return v;
    }

    static View emptyView(Context ctx, String msg) {
        TextView t = text(ctx, msg, 14, TEXT_MUTED);
        t.setGravity(Gravity.CENTER);
        t.setPadding(dp(ctx, 16), dp(ctx, 36), dp(ctx, 16), dp(ctx, 36));
        return t;
    }

    static View errorView(Context ctx, String msg) {
        TextView t = text(ctx, msg, 13, DANGER);
        t.setPadding(dp(ctx, 12), dp(ctx, 12), dp(ctx, 12), dp(ctx, 12));
        t.setBackground(roundRect(ctx, DANGER_SOFT, 8, Color.parseColor("#FECACA"), 1));
        return t;
    }

    static LinearLayout statCard(Context ctx, String label, String value, int valueColor, View.OnClickListener onClick) {
        LinearLayout c = card(ctx);
        c.setPadding(dp(ctx, 12), dp(ctx, 10), dp(ctx, 12), dp(ctx, 10));
        TextView tvLabel = text(ctx, label, 12, TEXT_SUB);
        TextView tvVal = title(ctx, value, 20);
        tvVal.setTextColor(valueColor);
        tvVal.setPadding(0, dp(ctx, 2), 0, 0);
        c.addView(tvLabel);
        c.addView(tvVal);
        if (onClick != null) {
            c.setOnClickListener(onClick);
        }
        return c;
    }

    static void toast(Context ctx, String s) {
        Toast.makeText(ctx, s, Toast.LENGTH_SHORT).show();
    }

    static void dial(Context ctx, String phone) {
        if (phone == null || phone.trim().isEmpty()) {
            toast(ctx, "无电话号码");
            return;
        }
        try {
            ctx.startActivity(new Intent(Intent.ACTION_DIAL, Uri.parse("tel:" + phone.trim())));
        } catch (Exception e) {
            toast(ctx, "无法拉起拨号：" + e.getMessage());
        }
    }

    static void copy(Context ctx, String label, String text) {
        if (text == null || text.trim().isEmpty()) {
            toast(ctx, "无内容可复制");
            return;
        }
        ClipboardManager cm = (ClipboardManager) ctx.getSystemService(Context.CLIPBOARD_SERVICE);
        if (cm != null) {
            cm.setPrimaryClip(ClipData.newPlainText(label, text.trim()));
            toast(ctx, "已复制" + label);
        }
    }

    static String shortTime(String dt) {
        if (dt == null || dt.isEmpty() || "null".equals(dt)) {
            return "";
        }
        return dt.length() > 16 ? dt.substring(0, 16) : dt;
    }

    static String formatDuration(int sec) {
        if (sec <= 0) return "0s";
        int m = sec / 60;
        int s = sec % 60;
        if (m > 0) return m + "分" + (s < 10 ? "0" : "") + s + "秒";
        return s + "秒";
    }

    static String formatMoney(double val) {
        if (val >= 10000) {
            return String.format(Locale.CHINA, "¥%.1f万", val / 10000.0);
        }
        if (Math.abs(val - Math.rint(val)) < 0.01) {
            return String.format(Locale.CHINA, "¥%.0f", val);
        }
        return String.format(Locale.CHINA, "¥%.2f", val);
    }

    static String futureDateTime(int daysAhead, int hour) {
        Calendar cal = Calendar.getInstance();
        cal.add(Calendar.DAY_OF_YEAR, daysAhead);
        cal.set(Calendar.HOUR_OF_DAY, hour);
        cal.set(Calendar.MINUTE, 0);
        cal.set(Calendar.SECOND, 0);
        return new SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.CHINA).format(cal.getTime());
    }

    static boolean isAlive(Activity act) {
        return act != null && !act.isFinishing() && !act.isDestroyed();
    }

    static String optStr(org.json.JSONObject o, String key, String def) {
        if (o == null || o.isNull(key)) return def;
        String s = o.optString(key, def);
        return "null".equals(s) ? def : s;
    }

    /** 全局 401 处理：清空失效 Token 并跳转登录页 */
    static void handleAuthExpired(Activity act, Store store) {
        handleAuthExpired(act, store, "登录已失效，请重新登录");
    }

    static void handleAuthExpired(Activity act, Store store, String message) {
        store.clearSession();
        if (!isAlive(act)) return;
        toast(act, message);
        Intent i = new Intent(act, LoginActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        act.startActivity(i);
        act.finish();
    }

    /** 选择目录预设弹窗 */
    static void showDirPresetDialog(Context ctx, EditText target) {
        String[] labels = new String[DIR_PRESETS.length];
        for (int i = 0; i < DIR_PRESETS.length; i++) {
            labels[i] = DIR_PRESETS[i][0] + "\n" + DIR_PRESETS[i][1];
        }
        new AlertDialog.Builder(ctx)
                .setTitle("选择手机录音目录")
                .setItems(labels, (d, which) -> target.setText(DIR_PRESETS[which][1]))
                .setNegativeButton("取消", null)
                .show();
    }

    /** 公共写跟进弹窗（带快捷话术 + 跟进方式 + 下次跟进快捷预设） */
    static void showFollowUpDialog(Activity act, Store store, int customerId, String customerName, Runnable onSaved) {
        LinearLayout box = new LinearLayout(act);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setPadding(dp(act, 16), dp(act, 10), dp(act, 16), dp(act, 4));

        final String[] selectedType = {FOLLOW_TYPES[0]};
        final String[] selectedNext = {""};

        // 跟进方式 chips
        TextView lblType = text(act, "跟进方式", 12, TEXT_SUB);
        box.addView(lblType);
        LinearLayout typeRow = new LinearLayout(act);
        typeRow.setOrientation(LinearLayout.HORIZONTAL);
        typeRow.setPadding(0, dp(act, 4), 0, dp(act, 8));
        Button[] typeBtns = new Button[FOLLOW_TYPES.length];
        for (int i = 0; i < FOLLOW_TYPES.length; i++) {
            final int idx = i;
            Button bt = outlineBtn(act, FOLLOW_TYPES[i], v -> {
                selectedType[0] = FOLLOW_TYPES[idx];
                for (int j = 0; j < typeBtns.length; j++) {
                    boolean active = j == idx;
                    typeBtns[j].setTextColor(active ? PRIMARY : TEXT_SUB);
                    typeBtns[j].setBackground(roundRect(act, active ? PRIMARY_SOFT : CARD, 6, active ? PRIMARY_LINE : BORDER, 1));
                }
            });
            bt.setTextSize(11);
            bt.setMinHeight(dp(act, 30));
            bt.setPadding(dp(act, 4), dp(act, 4), dp(act, 4), dp(act, 4));
            if (i == 0) {
                bt.setTextColor(PRIMARY);
                bt.setBackground(roundRect(act, PRIMARY_SOFT, 6, PRIMARY_LINE, 1));
            }
            typeBtns[i] = bt;
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
            lp.rightMargin = i < FOLLOW_TYPES.length - 1 ? dp(act, 4) : 0;
            typeRow.addView(bt, lp);
        }
        box.addView(typeRow);

        // 内容输入
        EditText etContent = new EditText(act);
        etContent.setHint("记录本次沟通要点（至少 2 个字）");
        etContent.setMinLines(3);
        etContent.setGravity(Gravity.TOP | Gravity.START);
        etContent.setTextSize(14);
        etContent.setTextColor(TEXT_MAIN);
        etContent.setPadding(dp(act, 10), dp(act, 10), dp(act, 10), dp(act, 10));
        etContent.setBackground(roundRect(act, SURFACE, 8, BORDER, 1));

        // 快捷话术（2 行 × 3 个）
        TextView lblPhrase = text(act, "快捷话术", 12, TEXT_SUB);
        lblPhrase.setPadding(0, dp(act, 2), 0, dp(act, 4));
        box.addView(lblPhrase);
        LinearLayout row1 = new LinearLayout(act);
        LinearLayout row2 = new LinearLayout(act);
        row1.setOrientation(LinearLayout.HORIZONTAL);
        row2.setOrientation(LinearLayout.HORIZONTAL);
        for (int i = 0; i < QUICK_PHRASES.length; i++) {
            final String phrase = QUICK_PHRASES[i];
            Button chip = outlineBtn(act, phrase, v -> {
                String cur = etContent.getText().toString().trim();
                etContent.setText(cur.isEmpty() ? phrase : cur + "；" + phrase);
                etContent.setSelection(etContent.getText().length());
            });
            chip.setTextSize(11);
            chip.setMinHeight(dp(act, 30));
            chip.setPadding(dp(act, 4), dp(act, 4), dp(act, 4), dp(act, 4));
            LinearLayout.LayoutParams clp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
            clp.rightMargin = (i % 3 < 2) ? dp(act, 4) : 0;
            clp.bottomMargin = dp(act, 6);
            (i < 3 ? row1 : row2).addView(chip, clp);
        }
        box.addView(row1);
        box.addView(row2);
        box.addView(etContent);

        // 下次跟进时间预设
        TextView lblNext = text(act, "下次跟进时间（可选）", 12, TEXT_SUB);
        lblNext.setPadding(0, dp(act, 8), 0, dp(act, 4));
        box.addView(lblNext);
        final String[] nextLabels = {"不设置", "明天", "3天后", "下周"};
        final String[] nextVals = {"", futureDateTime(1, 10), futureDateTime(3, 10), futureDateTime(7, 10)};
        LinearLayout nextRow = new LinearLayout(act);
        nextRow.setOrientation(LinearLayout.HORIZONTAL);
        Button[] nextBtns = new Button[nextLabels.length];
        for (int i = 0; i < nextLabels.length; i++) {
            final int idx = i;
            Button bt = outlineBtn(act, nextLabels[i], v -> {
                selectedNext[0] = nextVals[idx];
                for (int j = 0; j < nextBtns.length; j++) {
                    boolean active = j == idx;
                    nextBtns[j].setTextColor(active ? PRIMARY : TEXT_SUB);
                    nextBtns[j].setBackground(roundRect(act, active ? PRIMARY_SOFT : CARD, 6, active ? PRIMARY_LINE : BORDER, 1));
                }
            });
            bt.setTextSize(11);
            bt.setMinHeight(dp(act, 30));
            bt.setPadding(dp(act, 4), dp(act, 4), dp(act, 4), dp(act, 4));
            if (i == 0) {
                bt.setTextColor(PRIMARY);
                bt.setBackground(roundRect(act, PRIMARY_SOFT, 6, PRIMARY_LINE, 1));
            }
            nextBtns[i] = bt;
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
            lp.rightMargin = i < nextLabels.length - 1 ? dp(act, 4) : 0;
            nextRow.addView(bt, lp);
        }
        box.addView(nextRow);

        new AlertDialog.Builder(act)
                .setTitle("写跟进 · " + customerName)
                .setView(box)
                .setPositiveButton("保存", (d, w) -> {
                    String content = etContent.getText().toString().trim();
                    if (content.length() < 2) {
                        toast(act, "跟进内容至少 2 个字");
                        return;
                    }
                    new Thread(() -> {
                        Api.Result r = Api.addFollowUp(store.server(), store.token(), customerId,
                                content, selectedType[0], selectedNext[0], "");
                        act.runOnUiThread(() -> {
                            if (r.status == 401) {
                                handleAuthExpired(act, store);
                            } else if (r.ok()) {
                                toast(act, "跟进已保存");
                                if (onSaved != null) onSaved.run();
                            } else {
                                toast(act, "保存失败：" + r.message);
                            }
                        });
                    }).start();
                })
                .setNegativeButton("取消", null)
                .show();
    }
}
