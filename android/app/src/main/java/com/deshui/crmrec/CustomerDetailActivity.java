package com.deshui.crmrec;

import android.app.Activity;
import android.app.AlertDialog;
import android.graphics.Color;
import android.os.Bundle;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * 客户详情页：资料、标签、拨号、复制微信、写跟进、改状态（含成交金额）、改优先级、公海领取/回收、历史跟进与日志
 */
public class CustomerDetailActivity extends Activity {
    public static final String EXTRA_ID = "customer_id";

    private Store store;
    private int customerId;
    private LinearLayout content;
    private TextView tvTitle;

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        store = new Store(this);
        customerId = getIntent().getIntExtra(EXTRA_ID, 0);
        if (customerId <= 0) {
            Ui.toast(this, "无效的客户 ID");
            finish();
            return;
        }

        LinearLayout page = new LinearLayout(this);
        page.setOrientation(LinearLayout.VERTICAL);
        page.setBackgroundColor(Ui.BG);

        // 顶部栏
        LinearLayout topBar = new LinearLayout(this);
        topBar.setOrientation(LinearLayout.HORIZONTAL);
        topBar.setGravity(Gravity.CENTER_VERTICAL);
        topBar.setPadding(Ui.dp(this, 12), Ui.dp(this, 10), Ui.dp(this, 14), Ui.dp(this, 10));
        topBar.setBackgroundColor(Color.WHITE);

        Button btnBack = Ui.outlineBtn(this, "返回", v -> finish());
        topBar.addView(btnBack);

        tvTitle = Ui.title(this, "客户详情", 17);
        tvTitle.setPadding(Ui.dp(this, 12), 0, Ui.dp(this, 8), 0);
        topBar.addView(tvTitle, Ui.weight1());

        Button btnRefresh = Ui.outlineBtn(this, "刷新", v -> load());
        topBar.addView(btnRefresh);
        page.addView(topBar);

        ScrollView sv = new ScrollView(this);
        content = new LinearLayout(this);
        content.setOrientation(LinearLayout.VERTICAL);
        content.setPadding(Ui.dp(this, 14), Ui.dp(this, 12), Ui.dp(this, 14), Ui.dp(this, 24));
        sv.addView(content);
        page.addView(sv, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f));

        setContentView(page);
        load();
    }

    private void load() {
        content.removeAllViews();
        content.addView(Ui.emptyView(this, "加载中…"));
        new Thread(() -> {
            Api.Result r = Api.customerDetail(store.server(), store.token(), customerId);
            runOnUiThread(() -> {
                content.removeAllViews();
                if (r.status == 401) {
                    Ui.handleAuthExpired(this, store);
                    return;
                }
                if (!r.ok() || r.json == null) {
                    content.addView(Ui.errorView(this, "加载失败：" + r.message));
                    return;
                }
                render(r.json);
            });
        }).start();
    }

    private void render(JSONObject data) {
        JSONObject c = data.optJSONObject("customer");
        if (c == null) {
            content.addView(Ui.errorView(this, "客户数据为空"));
            return;
        }
        JSONObject perms = data.optJSONObject("permissions");
        JSONObject options = data.optJSONObject("options");
        JSONArray nextStatuses = data.optJSONArray("next_statuses");
        JSONArray followups = data.optJSONArray("followups");
        JSONArray logs = data.optJSONArray("logs");

        final String name = c.optString("name", "未命名客户");
        final String phone = c.optString("phone", "");
        final String wechat = c.optString("wechat", "");
        final String status = c.optString("status", "");
        final String statusLabel = c.optString("status_label", status);
        final String priority = c.optString("priority", "");
        final String priorityLabel = c.optString("priority_label", priority);
        final boolean isPool = c.optBoolean("is_pool", false);
        tvTitle.setText(name);

        // 头部卡片
        LinearLayout headCard = Ui.card(this);
        LinearLayout titleRow = new LinearLayout(this);
        titleRow.setOrientation(LinearLayout.HORIZONTAL);
        titleRow.setGravity(Gravity.CENTER_VERTICAL);
        titleRow.addView(Ui.title(this, name, 19), Ui.weight1());
        if (!statusLabel.isEmpty()) {
            titleRow.addView(Ui.statusBadge(this, status, statusLabel));
        }
        if (!priorityLabel.isEmpty()) {
            TextView pb = Ui.priorityBadge(this, priority, priorityLabel);
            LinearLayout.LayoutParams plp = new LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT, LinearLayout.LayoutParams.WRAP_CONTENT);
            plp.leftMargin = Ui.dp(this, 6);
            titleRow.addView(pb, plp);
        }
        headCard.addView(titleRow);

        String company = c.optString("company", "");
        String owner = isPool ? "公海池" : c.optString("owner_name", "未分配");
        headCard.addView(Ui.text(this, (company.isEmpty() || "null".equals(company) ? "" : company + " · ")
                + "跟进人：" + owner + " · 已跟进 " + c.optInt("follow_count", 0) + " 次", 13, Ui.TEXT_SUB));

        // 标签
        JSONArray tags = c.optJSONArray("tags");
        if (tags != null && tags.length() > 0) {
            LinearLayout tagRow = new LinearLayout(this);
            tagRow.setOrientation(LinearLayout.HORIZONTAL);
            tagRow.setPadding(0, Ui.dp(this, 8), 0, 0);
            for (int i = 0; i < Math.min(tags.length(), 6); i++) {
                String t = tags.optString(i, "");
                if (t.isEmpty()) continue;
                TextView chip = Ui.badge(this, t, Ui.TEXT_SUB, Ui.SURFACE, Ui.BORDER);
                LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                        LinearLayout.LayoutParams.WRAP_CONTENT, LinearLayout.LayoutParams.WRAP_CONTENT);
                lp.rightMargin = Ui.dp(this, 6);
                tagRow.addView(chip, lp);
            }
            headCard.addView(tagRow);
        }

        // 操作按钮行 1：拨打 / 复制微信 / 写跟进
        LinearLayout act1 = new LinearLayout(this);
        act1.setOrientation(LinearLayout.HORIZONTAL);
        act1.setPadding(0, Ui.dp(this, 12), 0, 0);
        if (!phone.isEmpty() && !"null".equals(phone)) {
            Button bDial = Ui.outlineBtn(this, "拨打电话", v -> Ui.dial(this, phone));
            LinearLayout.LayoutParams lp = Ui.weight1();
            lp.rightMargin = Ui.dp(this, 6);
            act1.addView(bDial, lp);
        }
        if (!wechat.isEmpty() && !"null".equals(wechat)) {
            Button bWx = Ui.outlineBtn(this, "复制微信", v -> Ui.copy(this, "微信号", wechat));
            LinearLayout.LayoutParams lp = Ui.weight1();
            lp.rightMargin = Ui.dp(this, 6);
            act1.addView(bWx, lp);
        }
        if (perms != null && perms.optBoolean("follow", false)) {
            Button bFollow = Ui.primaryBtn(this, "写跟进", v -> Ui.showFollowUpDialog(this, store, customerId, name, this::load));
            act1.addView(bFollow, Ui.weight1());
        } else if (perms != null && perms.optBoolean("claim", false)) {
            Button bClaim = Ui.primaryBtn(this, "领取客户", v -> doClaim());
            act1.addView(bClaim, Ui.weight1());
        }
        if (act1.getChildCount() > 0) headCard.addView(act1);

        // 操作按钮行 2：改状态 / 改优先级 / 回收公海
        LinearLayout act2 = new LinearLayout(this);
        act2.setOrientation(LinearLayout.HORIZONTAL);
        act2.setPadding(0, Ui.dp(this, 8), 0, 0);
        boolean canEdit = perms != null && perms.optBoolean("edit", false);
        if (canEdit && nextStatuses != null && nextStatuses.length() > 0) {
            Button bStatus = Ui.outlineBtn(this, "变更状态", v -> showStatusDialog(nextStatuses, perms.optBoolean("deal", false)));
            LinearLayout.LayoutParams lp = Ui.weight1();
            lp.rightMargin = Ui.dp(this, 6);
            act2.addView(bStatus, lp);
        }
        if (canEdit && options != null && options.optJSONArray("priorities") != null) {
            Button bPrio = Ui.outlineBtn(this, "调优先级", v -> showPriorityDialog(options.optJSONArray("priorities")));
            LinearLayout.LayoutParams lp = Ui.weight1();
            lp.rightMargin = Ui.dp(this, 6);
            act2.addView(bPrio, lp);
        }
        if (perms != null && perms.optBoolean("recycle", false)) {
            Button bRecycle = Ui.dangerBtn(this, "回收公海", v -> confirmRecycle());
            act2.addView(bRecycle, Ui.weight1());
        }
        if (act2.getChildCount() > 0) headCard.addView(act2);

        content.addView(headCard, Ui.cardLp(this));

        // 资料卡片
        LinearLayout infoCard = Ui.card(this);
        infoCard.addView(Ui.cardTitle(this, "客户资料"));
        addRow(infoCard, "联系电话", val(c, "phone") + (val(c, "phone_area").isEmpty() ? "" : " (" + val(c, "phone_area") + ")"));
        addRow(infoCard, "微信号", val(c, "wechat"));
        addRow(infoCard, "邮箱", val(c, "email"));
        addRow(infoCard, "行业", val(c, "industry"));
        addRow(infoCard, "地区", val(c, "region"));
        addRow(infoCard, "来源渠道", val(c, "source"));
        addRow(infoCard, "客户意向", val(c, "intent_label"));
        if (!c.isNull("deal_amount")) {
            addRow(infoCard, "成交金额", Ui.formatMoney(c.optDouble("deal_amount", 0)));
        }
        addRow(infoCard, "下次跟进", Ui.shortTime(val(c, "next_follow_at")));
        addRow(infoCard, "上次跟进", Ui.shortTime(val(c, "last_follow_at")));
        addRow(infoCard, "备注", val(c, "remark"));
        content.addView(infoCard, Ui.cardLp(this));

        // 跟进历史卡片
        LinearLayout fuCard = Ui.card(this);
        fuCard.addView(Ui.cardTitle(this, "跟进记录（" + (followups == null ? 0 : followups.length()) + "）"));
        if (followups == null || followups.length() == 0) {
            fuCard.addView(Ui.text(this, "暂无跟进记录", 13, Ui.TEXT_MUTED));
        } else {
            for (int i = 0; i < followups.length(); i++) {
                JSONObject f = followups.optJSONObject(i);
                if (f == null) continue;
                if (i > 0) fuCard.addView(Ui.divider(this));
                LinearLayout row = new LinearLayout(this);
                row.setOrientation(LinearLayout.HORIZONTAL);
                row.setGravity(Gravity.CENTER_VERTICAL);
                String who = f.optString("user_name", "");
                String type = f.optString("follow_type", "");
                row.addView(Ui.title(this, who + (type.isEmpty() || "null".equals(type) ? "" : " · " + type), 13), Ui.weight1());
                row.addView(Ui.text(this, Ui.shortTime(f.optString("follow_at", "")), 11, Ui.TEXT_MUTED));
                fuCard.addView(row);
                TextView body = Ui.text(this, f.optString("content", ""), 14, Ui.TEXT_MAIN);
                body.setPadding(0, Ui.dp(this, 4), 0, 0);
                fuCard.addView(body);
            }
        }
        content.addView(fuCard, Ui.cardLp(this));

        // 操作日志卡片
        if (logs != null && logs.length() > 0) {
            LinearLayout logCard = Ui.card(this);
            logCard.addView(Ui.cardTitle(this, "动态日志"));
            for (int i = 0; i < Math.min(logs.length(), 10); i++) {
                JSONObject l = logs.optJSONObject(i);
                if (l == null) continue;
                String line = Ui.shortTime(l.optString("created_at", "")) + "  "
                        + l.optString("operator", "系统") + "：" + l.optString("action", "");
                String reason = l.optString("reason", "");
                if (!reason.isEmpty() && !"null".equals(reason)) line += "（" + reason + "）";
                TextView tv = Ui.text(this, line, 12, Ui.TEXT_SUB);
                tv.setPadding(0, Ui.dp(this, 3), 0, Ui.dp(this, 3));
                logCard.addView(tv);
            }
            content.addView(logCard, Ui.cardLp(this));
        }
    }

    private void addRow(LinearLayout parent, String label, String value) {
        if (value == null || value.isEmpty()) return;
        LinearLayout row = new LinearLayout(this);
        row.setOrientation(LinearLayout.HORIZONTAL);
        row.setPadding(0, Ui.dp(this, 4), 0, Ui.dp(this, 4));
        TextView k = Ui.text(this, label, 13, Ui.TEXT_SUB);
        k.setWidth(Ui.dp(this, 78));
        TextView v = Ui.text(this, value, 13, Ui.TEXT_MAIN);
        row.addView(k);
        row.addView(v, Ui.weight1());
        parent.addView(row);
    }

    private String val(JSONObject o, String key) {
        String s = o.optString(key, "");
        return "null".equals(s) ? "" : s;
    }

    private void showStatusDialog(JSONArray nextStatuses, boolean canDeal) {
        java.util.List<String> labels = new java.util.ArrayList<>();
        java.util.List<String> keys = new java.util.ArrayList<>();
        for (int i = 0; i < nextStatuses.length(); i++) {
            JSONObject item = nextStatuses.optJSONObject(i);
            if (item == null) continue;
            String k = item.optString("key", "");
            if ("deal".equals(k) && !canDeal) continue;
            keys.add(k);
            labels.add(item.optString("label", k));
        }
        if (keys.isEmpty()) {
            Ui.toast(this, "当前没有可流转的状态");
            return;
        }
        new AlertDialog.Builder(this)
                .setTitle("变更客户状态")
                .setItems(labels.toArray(new String[0]), (d, which) -> {
                    String statusKey = keys.get(which);
                    if ("deal".equals(statusKey)) {
                        promptDealAmount(statusKey, labels.get(which));
                    } else {
                        doChangeStatus(statusKey, "", "");
                    }
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void promptDealAmount(String statusKey, String label) {
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setPadding(Ui.dp(this, 18), Ui.dp(this, 10), Ui.dp(this, 18), Ui.dp(this, 4));
        EditText etAmount = Ui.edit(this, "成交金额（元，必填）", "");
        etAmount.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        EditText etRemark = Ui.edit(this, "备注（可选）", "");
        box.addView(etAmount);
        box.addView(etRemark, Ui.fieldLp(this));
        new AlertDialog.Builder(this)
                .setTitle("标记为「" + label + "」")
                .setView(box)
                .setPositiveButton("确定", (d, w) -> {
                    String amt = etAmount.getText().toString().trim();
                    if (amt.isEmpty()) {
                        Ui.toast(this, "请输入成交金额");
                        return;
                    }
                    doChangeStatus(statusKey, etRemark.getText().toString().trim(), amt);
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void doChangeStatus(String statusKey, String remark, String dealAmount) {
        new Thread(() -> {
            Api.Result r = Api.changeStatus(store.server(), store.token(), customerId, statusKey, remark, dealAmount);
            runOnUiThread(() -> {
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                Ui.toast(this, r.ok() ? "状态已更新" : "操作失败：" + r.message);
                if (r.ok()) load();
            });
        }).start();
    }

    private void showPriorityDialog(JSONArray priorities) {
        String[] labels = new String[priorities.length()];
        String[] keys = new String[priorities.length()];
        for (int i = 0; i < priorities.length(); i++) {
            JSONObject o = priorities.optJSONObject(i);
            keys[i] = o != null ? o.optString("key", "") : "";
            labels[i] = o != null ? o.optString("label", keys[i]) : "";
        }
        new AlertDialog.Builder(this)
                .setTitle("调整优先级")
                .setItems(labels, (d, which) -> new Thread(() -> {
                    Api.Result r = Api.changePriority(store.server(), store.token(), customerId, keys[which]);
                    runOnUiThread(() -> {
                        if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                        Ui.toast(this, r.ok() ? "优先级已更新" : "操作失败：" + r.message);
                        if (r.ok()) load();
                    });
                }).start())
                .setNegativeButton("取消", null)
                .show();
    }

    private void doClaim() {
        new Thread(() -> {
            Api.Result r = Api.claim(store.server(), store.token(), customerId);
            runOnUiThread(() -> {
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                Ui.toast(this, r.ok() ? "领取成功" : "领取失败：" + r.message);
                if (r.ok()) load();
            });
        }).start();
    }

    private void confirmRecycle() {
        new AlertDialog.Builder(this)
                .setTitle("回收至公海池")
                .setMessage("确认将该客户回收至公海池吗？")
                .setPositiveButton("确认回收", (d, w) -> new Thread(() -> {
                    Api.Result r = Api.recycle(store.server(), store.token(), customerId, "移动端手动回收");
                    runOnUiThread(() -> {
                        if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                        Ui.toast(this, r.ok() ? "已回收至公海池" : "操作失败：" + r.message);
                        if (r.ok()) load();
                    });
                }).start())
                .setNegativeButton("取消", null)
                .show();
    }
}
