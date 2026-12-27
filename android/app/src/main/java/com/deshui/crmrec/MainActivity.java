package com.deshui.crmrec;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.Typeface;
import android.media.MediaPlayer;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.os.PowerManager;
import android.provider.Settings;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.List;

/**
 * 统一五 Tab 底部导航主界面（零第三方依赖）：
 *   0 工作台（统计概览、快捷入口、同步状态）
 *   1 客户（全部 / 公海池、搜索、分页、拨号、写跟进、领取、进入详情）
 *   2 提醒（今日待跟进 / 已逾期 / 回收预警）
 *   3 录音（本地待传与失败重试队列 + 云端录音列表/AI分析/在线播放）
 *   4 我的（账号信息、多品牌目录预设、权限与电池优化引导、挂断提醒、改密、更新、退出）
 */
public class MainActivity extends Activity {
    public static final String EXTRA_TAB = "tab";

    private static final int TAB_DASH = 0;
    private static final int TAB_CUSTOMERS = 1;
    private static final int TAB_REMINDERS = 2;
    private static final int TAB_RECORDINGS = 3;
    private static final int TAB_PROFILE = 4;

    private static final String[] TAB_LABELS = {"工作台", "客户", "提醒", "录音", "我的"};

    private Store store;
    private TextView tvTopTitle, tvReminderBadge;
    private Button btnTopAction;
    private FrameLayout bodyFrame;
    private final LinearLayout[] tabViews = new LinearLayout[5];
    private final TextView[] navTexts = new TextView[5];
    private final TextView[] navDots = new TextView[5];
    private int currentTab = TAB_DASH;

    // 客户 Tab 状态
    private EditText etCustKw;
    private LinearLayout custList;
    private TextView tvCustCount;
    private Button btnScopeAll, btnScopePool, btnCustMore;
    private String custScope = "";
    private int custPage = 1, custPages = 1;

    // 提醒 Tab 状态
    private LinearLayout remList;
    private Button btnRemToday, btnRemOverdue, btnRemStalled;
    private int remMode = 0;
    private JSONObject lastReminders;

    // 录音 Tab 状态
    private LinearLayout recLocalBox, recCloudBox;
    private Button btnRecMore;
    private int recPage = 1, recPages = 1;
    private MediaPlayer mediaPlayer;

    // 工作台与个人中心
    private LinearLayout dashContainer, profileContainer;

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        store = new Store(this);

        if (store.token().isEmpty() || store.server().isEmpty()) {
            Intent i = new Intent(this, LoginActivity.class);
            startActivity(i);
            finish();
            return;
        }

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(Ui.BG);

        // 顶部栏
        LinearLayout topBar = new LinearLayout(this);
        topBar.setOrientation(LinearLayout.HORIZONTAL);
        topBar.setGravity(Gravity.CENTER_VERTICAL);
        topBar.setPadding(Ui.dp(this, 16), Ui.dp(this, 12), Ui.dp(this, 14), Ui.dp(this, 10));
        topBar.setBackgroundColor(Color.WHITE);

        tvTopTitle = Ui.title(this, "工作台", 19);
        topBar.addView(tvTopTitle, Ui.weight1());

        btnTopAction = Ui.outlineBtn(this, "刷新", v -> refreshCurrentTab());
        btnTopAction.setTextSize(12);
        btnTopAction.setMinHeight(Ui.dp(this, 32));
        btnTopAction.setPadding(Ui.dp(this, 12), Ui.dp(this, 4), Ui.dp(this, 12), Ui.dp(this, 4));
        topBar.addView(btnTopAction);
        root.addView(topBar);

        View topLine = new View(this);
        topLine.setBackgroundColor(Ui.BORDER);
        root.addView(topLine, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 1));

        // 主内容区
        bodyFrame = new FrameLayout(this);
        tabViews[TAB_DASH] = buildDashTab();
        tabViews[TAB_CUSTOMERS] = buildCustomersTab();
        tabViews[TAB_REMINDERS] = buildRemindersTab();
        tabViews[TAB_RECORDINGS] = buildRecordingsTab();
        tabViews[TAB_PROFILE] = buildProfileTab();
        for (View v : tabViews) {
            bodyFrame.addView(v, new FrameLayout.LayoutParams(
                    FrameLayout.LayoutParams.MATCH_PARENT, FrameLayout.LayoutParams.MATCH_PARENT));
        }
        root.addView(bodyFrame, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f));

        // 底部导航栏
        View botLine = new View(this);
        botLine.setBackgroundColor(Ui.BORDER);
        root.addView(botLine, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 1));

        LinearLayout navBar = new LinearLayout(this);
        navBar.setOrientation(LinearLayout.HORIZONTAL);
        navBar.setBackgroundColor(Color.WHITE);
        navBar.setPadding(0, Ui.dp(this, 6), 0, Ui.dp(this, 8));

        for (int i = 0; i < TAB_LABELS.length; i++) {
            final int idx = i;
            LinearLayout item = new LinearLayout(this);
            item.setOrientation(LinearLayout.VERTICAL);
            item.setGravity(Gravity.CENTER_HORIZONTAL);
            item.setPadding(0, Ui.dp(this, 2), 0, Ui.dp(this, 2));

            FrameLayout iconWrap = new FrameLayout(this);
            TextView dot = new TextView(this);
            dot.setText(tabGlyph(i));
            dot.setTextSize(16);
            dot.setGravity(Gravity.CENTER);
            navDots[i] = dot;
            iconWrap.addView(dot, new FrameLayout.LayoutParams(
                    FrameLayout.LayoutParams.WRAP_CONTENT, FrameLayout.LayoutParams.WRAP_CONTENT, Gravity.CENTER));

            if (i == TAB_REMINDERS) {
                tvReminderBadge = new TextView(this);
                tvReminderBadge.setTextColor(Color.WHITE);
                tvReminderBadge.setTextSize(10);
                tvReminderBadge.setGravity(Gravity.CENTER);
                tvReminderBadge.setPadding(Ui.dp(this, 4), 0, Ui.dp(this, 4), 0);
                tvReminderBadge.setBackground(Ui.roundRect(this, Ui.DANGER, 999, Ui.DANGER, 0));
                tvReminderBadge.setVisibility(View.GONE);
                FrameLayout.LayoutParams blp = new FrameLayout.LayoutParams(
                        FrameLayout.LayoutParams.WRAP_CONTENT, Ui.dp(this, 16), Gravity.TOP | Gravity.END);
                blp.leftMargin = Ui.dp(this, 18);
                iconWrap.addView(tvReminderBadge, blp);
            }
            item.addView(iconWrap, new LinearLayout.LayoutParams(Ui.dp(this, 48), Ui.dp(this, 22)));

            TextView lbl = Ui.text(this, TAB_LABELS[i], 11, Ui.TEXT_MUTED);
            lbl.setGravity(Gravity.CENTER);
            navTexts[i] = lbl;
            item.addView(lbl);

            item.setOnClickListener(v -> switchTab(idx));
            navBar.addView(item, new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f));
        }
        root.addView(navBar);

        setContentView(root);

        if (Build.VERSION.SDK_INT >= 33
                && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, 1);
        }

        int initial = getIntent().getIntExtra(EXTRA_TAB, TAB_DASH);
        switchTab(Math.max(0, Math.min(4, initial)));
    }

    private String tabGlyph(int i) {
        switch (i) {
            case TAB_DASH: return "◈";
            case TAB_CUSTOMERS: return "◎";
            case TAB_REMINDERS: return "◷";
            case TAB_RECORDINGS: return "◉";
            default: return "◌";
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        if (intent != null && intent.hasExtra(EXTRA_TAB)) {
            switchTab(Math.max(0, Math.min(4, intent.getIntExtra(EXTRA_TAB, TAB_DASH))));
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (store.token().isEmpty()) {
            Ui.handleAuthExpired(this, store);
            return;
        }
        refreshCurrentTab();
    }

    @Override
    protected void onPause() {
        super.onPause();
        releasePlayer();
    }

    @Override
    protected void onDestroy() {
        releasePlayer();
        super.onDestroy();
    }

    private void switchTab(int idx) {
        releasePlayer();
        currentTab = idx;
        tvTopTitle.setText(TAB_LABELS[idx]);
        for (int i = 0; i < 5; i++) {
            tabViews[i].setVisibility(i == idx ? View.VISIBLE : View.GONE);
            boolean active = i == idx;
            navTexts[i].setTextColor(active ? Ui.PRIMARY : Ui.TEXT_MUTED);
            navTexts[i].setTypeface(active ? Typeface.DEFAULT_BOLD : Typeface.DEFAULT);
            navDots[i].setTextColor(active ? Ui.PRIMARY : Ui.TEXT_MUTED);
        }
        refreshCurrentTab();
    }

    private void refreshCurrentTab() {
        switch (currentTab) {
            case TAB_DASH: loadDashboard(); break;
            case TAB_CUSTOMERS: loadCustomers(1, false); break;
            case TAB_REMINDERS: loadReminders(); break;
            case TAB_RECORDINGS: renderLocalQueue(); loadRecordings(1, false); break;
            case TAB_PROFILE: renderProfile(); loadProfileFromServer(); break;
        }
    }

    private void updateReminderBadge(int count) {
        if (tvReminderBadge == null) return;
        if (count > 0) {
            tvReminderBadge.setText(count > 99 ? "99+" : String.valueOf(count));
            tvReminderBadge.setVisibility(View.VISIBLE);
        } else {
            tvReminderBadge.setVisibility(View.GONE);
        }
    }

    // =========================================================================
    // Tab 0: 工作台
    // =========================================================================
    private LinearLayout buildDashTab() {
        LinearLayout wrap = new LinearLayout(this);
        wrap.setOrientation(LinearLayout.VERTICAL);
        ScrollView sv = new ScrollView(this);
        dashContainer = new LinearLayout(this);
        dashContainer.setOrientation(LinearLayout.VERTICAL);
        dashContainer.setPadding(Ui.dp(this, 14), Ui.dp(this, 12), Ui.dp(this, 14), Ui.dp(this, 24));
        sv.addView(dashContainer);
        wrap.addView(sv, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.MATCH_PARENT));
        return wrap;
    }

    private void loadDashboard() {
        if (dashContainer.getChildCount() == 0) {
            dashContainer.addView(Ui.emptyView(this, "加载中…"));
        }
        new Thread(() -> {
            Api.Result r = Api.dashboard(store.server(), store.token());
            runOnUiThread(() -> {
                if (!Ui.isAlive(this)) return;
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                dashContainer.removeAllViews();

                // 问候与同步状态条
                LinearLayout syncCard = Ui.card(this);
                LinearLayout sh = new LinearLayout(this);
                sh.setOrientation(LinearLayout.HORIZONTAL);
                sh.setGravity(Gravity.CENTER_VERTICAL);
                sh.addView(Ui.title(this, "你好，" + store.realName(), 16), Ui.weight1());
                syncCard.addView(sh);
                boolean hasFiles = hasStorage();
                int pending = store.pendingCount();
                String syncText = "录音同步：" + (store.enabled() ? "运行中" : "已关闭")
                        + " · 累计已传 " + store.totalUploaded() + " 条"
                        + (pending > 0 ? " · 待重试 " + pending + " 条" : "")
                        + (hasFiles ? "" : "\n⚠ 尚未授予「所有文件访问」权限");
                TextView tvSync = Ui.text(this, syncText, 12, hasFiles ? Ui.TEXT_SUB : Ui.WARNING);
                tvSync.setPadding(0, Ui.dp(this, 4), 0, Ui.dp(this, 8));
                syncCard.addView(tvSync);

                LinearLayout sActs = new LinearLayout(this);
                sActs.setOrientation(LinearLayout.HORIZONTAL);
                Button bToggle = store.enabled()
                        ? Ui.dangerBtn(this, "停止同步", v -> { toggleSync(); loadDashboard(); })
                        : Ui.primaryBtn(this, "开启同步", v -> { toggleSync(); loadDashboard(); });
                LinearLayout.LayoutParams blp = Ui.weight1();
                blp.rightMargin = Ui.dp(this, 8);
                sActs.addView(bToggle, blp);
                sActs.addView(Ui.outlineBtn(this, hasFiles ? "立即扫描" : "去授权", v -> {
                    if (!hasFiles) askStorage();
                    else if (store.enabled()) { UploadService.triggerScan(this); Ui.toast(this, "已触发扫描"); }
                    else switchTab(TAB_PROFILE);
                }), Ui.weight1());
                syncCard.addView(sActs);
                dashContainer.addView(syncCard, Ui.cardLp(this));

                if (!r.ok() || r.json == null) {
                    dashContainer.addView(Ui.errorView(this, "统计加载失败：" + r.message));
                    return;
                }
                JSONObject st = r.json.optJSONObject("stats");
                if (st == null) return;

                int due = st.optInt("due_today", 0);
                int overdue = st.optInt("overdue", 0);
                updateReminderBadge(due + overdue);

                // KPI 网格（3 行 × 2 列）
                dashContainer.addView(kpiRow(
                        Ui.statCard(this, "总客户数", String.valueOf(st.optInt("total", 0)), Ui.TEXT_MAIN, v -> switchTab(TAB_CUSTOMERS)),
                        Ui.statCard(this, "今日新增", String.valueOf(st.optInt("today_created", 0)), Ui.PRIMARY, v -> switchTab(TAB_CUSTOMERS))
                ), Ui.cardLp(this));
                dashContainer.addView(kpiRow(
                        Ui.statCard(this, "今日待跟进", String.valueOf(due), Ui.WARNING, v -> { remMode = 0; switchTab(TAB_REMINDERS); }),
                        Ui.statCard(this, "已逾期跟进", String.valueOf(overdue), Ui.DANGER, v -> { remMode = 1; switchTab(TAB_REMINDERS); })
                ), Ui.cardLp(this));
                dashContainer.addView(kpiRow(
                        Ui.statCard(this, "已成交客户", String.valueOf(st.optInt("deal_count", 0)), Ui.SUCCESS, v -> switchTab(TAB_CUSTOMERS)),
                        Ui.statCard(this, "成交金额", Ui.formatMoney(st.optDouble("deal_amount", 0)), Ui.SUCCESS, null)
                ), Ui.cardLp(this));
                int poolCount = st.optInt("pool_count", 0);
                boolean canPool = r.json.has("can_view_pool") ? r.json.optBoolean("can_view_pool", false) : (poolCount > 0);
                store.setCanViewPool(canPool);
                if (btnScopePool != null) {
                    btnScopePool.setVisibility(canPool ? View.VISIBLE : View.GONE);
                }
                dashContainer.addView(kpiRow(
                        Ui.statCard(this, "公海池线索", canPool ? String.valueOf(poolCount) : "—", Ui.PRIMARY, canPool ? v -> {
                            custScope = "pool";
                            updateCustScopeBtns();
                            switchTab(TAB_CUSTOMERS);
                        } : null),
                        Ui.statCard(this, "回收预警", String.valueOf(st.optInt("stalled_count", 0)), Ui.WARNING, v -> { remMode = 2; switchTab(TAB_REMINDERS); })
                ), Ui.cardLp(this));
            });
        }).start();
    }

    private LinearLayout kpiRow(View left, View right) {
        LinearLayout row = new LinearLayout(this);
        row.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams lpL = Ui.weight1();
        lpL.rightMargin = Ui.dp(this, 8);
        row.addView(left, lpL);
        row.addView(right, Ui.weight1());
        return row;
    }

    // =========================================================================
    // Tab 1: 客户（全部 / 公海池）
    // =========================================================================
    private LinearLayout buildCustomersTab() {
        LinearLayout wrap = new LinearLayout(this);
        wrap.setOrientation(LinearLayout.VERTICAL);

        // 分段切换
        LinearLayout seg = new LinearLayout(this);
        seg.setOrientation(LinearLayout.HORIZONTAL);
        seg.setPadding(Ui.dp(this, 14), Ui.dp(this, 10), Ui.dp(this, 14), Ui.dp(this, 4));
        btnScopeAll = Ui.outlineBtn(this, "全部客户", v -> { custScope = ""; updateCustScopeBtns(); loadCustomers(1, false); });
        btnScopePool = Ui.outlineBtn(this, "公海池", v -> { custScope = "pool"; updateCustScopeBtns(); loadCustomers(1, false); });
        LinearLayout.LayoutParams slp = Ui.weight1();
        slp.rightMargin = Ui.dp(this, 8);
        seg.addView(btnScopeAll, slp);
        seg.addView(btnScopePool, Ui.weight1());
        wrap.addView(seg);
        updateCustScopeBtns();

        // 搜索栏
        LinearLayout searchBar = new LinearLayout(this);
        searchBar.setOrientation(LinearLayout.HORIZONTAL);
        searchBar.setGravity(Gravity.CENTER_VERTICAL);
        searchBar.setPadding(Ui.dp(this, 14), Ui.dp(this, 6), Ui.dp(this, 14), Ui.dp(this, 6));
        etCustKw = Ui.edit(this, "搜索姓名 / 电话 / 公司", "");
        etCustKw.setBackground(Ui.roundRect(this, Color.WHITE, 8, Ui.BORDER, 1));
        LinearLayout.LayoutParams skLp = Ui.weight1();
        skLp.rightMargin = Ui.dp(this, 8);
        searchBar.addView(etCustKw, skLp);
        searchBar.addView(Ui.primaryBtn(this, "查询", v -> loadCustomers(1, false)));
        wrap.addView(searchBar);

        tvCustCount = Ui.text(this, "", 12, Ui.TEXT_SUB);
        tvCustCount.setPadding(Ui.dp(this, 16), 0, Ui.dp(this, 16), Ui.dp(this, 4));
        wrap.addView(tvCustCount);

        ScrollView sv = new ScrollView(this);
        custList = new LinearLayout(this);
        custList.setOrientation(LinearLayout.VERTICAL);
        custList.setPadding(Ui.dp(this, 14), Ui.dp(this, 4), Ui.dp(this, 14), Ui.dp(this, 24));
        sv.addView(custList);
        wrap.addView(sv, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f));
        return wrap;
    }

    private void updateCustScopeBtns() {
        boolean isPool = "pool".equals(custScope);
        styleSegment(btnScopeAll, !isPool);
        styleSegment(btnScopePool, isPool);
    }

    private void styleSegment(Button bt, boolean active) {
        if (bt == null) return;
        bt.setTextColor(active ? Ui.PRIMARY : Ui.TEXT_SUB);
        bt.setBackground(Ui.roundRect(this, active ? Ui.PRIMARY_SOFT : Color.WHITE, 8, active ? Ui.PRIMARY_LINE : Ui.BORDER, 1));
    }

    private void loadCustomers(final int targetPage, final boolean append) {
        final String kw = etCustKw.getText().toString().trim();
        final String scope = custScope;
        if (!append) tvCustCount.setText("加载中…");
        new Thread(() -> {
            Api.Result r = Api.listCustomers(store.server(), store.token(), kw, scope, targetPage);
            runOnUiThread(() -> {
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                if (btnCustMore != null) { custList.removeView(btnCustMore); btnCustMore = null; }
                if (!r.ok() || r.json == null) {
                    if (!append) {
                        custList.removeAllViews();
                        tvCustCount.setText("");
                        custList.addView(Ui.errorView(this, "加载失败：" + r.message));
                    } else {
                        Ui.toast(this, "加载失败：" + r.message);
                    }
                    return;
                }
                JSONArray items = r.json.optJSONArray("items");
                int total = r.json.optInt("total", 0);
                custPage = Math.max(1, r.json.optInt("page", targetPage));
                custPages = Math.max(1, r.json.optInt("pages", 1));
                if (!append) custList.removeAllViews();
                tvCustCount.setText("共 " + total + " 条" + ("pool".equals(scope) ? "公海线索" : "客户"));
                if (!append && (items == null || items.length() == 0)) {
                    custList.addView(Ui.emptyView(this, "暂无符合条件的客户"));
                    return;
                }
                if (items != null) {
                    for (int i = 0; i < items.length(); i++) {
                        JSONObject c = items.optJSONObject(i);
                        if (c != null) custList.addView(buildCustomerCard(c, "pool".equals(scope)), Ui.cardLp(this));
                    }
                }
                if (custPage < custPages) {
                    btnCustMore = Ui.outlineBtn(this, "加载更多", v -> loadCustomers(custPage + 1, true));
                    custList.addView(btnCustMore, Ui.cardLp(this));
                }
            });
        }).start();
    }

    private View buildCustomerCard(JSONObject c, boolean isPoolTab) {
        final int id = c.optInt("id", 0);
        final String name = c.optString("name", "未命名客户");
        final String phone = c.optString("phone", "");
        final String company = c.optString("company", "");
        final String status = c.optString("status", "");
        final String statusLabel = c.optString("status_label", status);
        final String nextFollow = Ui.shortTime(c.optString("next_follow_at", ""));

        LinearLayout card = Ui.card(this);
        card.setOnClickListener(v -> openCustomerDetail(id));

        LinearLayout head = new LinearLayout(this);
        head.setOrientation(LinearLayout.HORIZONTAL);
        head.setGravity(Gravity.CENTER_VERTICAL);
        head.addView(Ui.title(this, name, 15), Ui.weight1());
        if (!statusLabel.isEmpty()) head.addView(Ui.statusBadge(this, status, statusLabel));
        card.addView(head);

        StringBuilder sub = new StringBuilder();
        if (!company.isEmpty() && !"null".equals(company)) sub.append(company).append(" · ");
        sub.append(phone.isEmpty() || "null".equals(phone) ? "无电话" : phone);
        if (!nextFollow.isEmpty()) sub.append("\n下次跟进：").append(nextFollow);
        TextView tvSub = Ui.text(this, sub.toString(), 13, Ui.TEXT_SUB);
        tvSub.setPadding(0, Ui.dp(this, 4), 0, Ui.dp(this, 6));
        card.addView(tvSub);

        JSONArray tags = c.optJSONArray("tags");
        if (tags != null && tags.length() > 0) {
            LinearLayout tagRow = new LinearLayout(this);
            tagRow.setOrientation(LinearLayout.HORIZONTAL);
            tagRow.setPadding(0, 0, 0, Ui.dp(this, 8));
            for (int i = 0; i < Math.min(tags.length(), 4); i++) {
                String t = tags.optString(i, "");
                if (t.isEmpty()) continue;
                TextView chip = Ui.badge(this, t, Ui.TEXT_SUB, Ui.SURFACE, Ui.BORDER);
                LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                        LinearLayout.LayoutParams.WRAP_CONTENT, LinearLayout.LayoutParams.WRAP_CONTENT);
                lp.rightMargin = Ui.dp(this, 5);
                tagRow.addView(chip, lp);
            }
            card.addView(tagRow);
        }

        LinearLayout actions = new LinearLayout(this);
        actions.setOrientation(LinearLayout.HORIZONTAL);
        if (!phone.isEmpty() && !"null".equals(phone)) {
            Button bDial = Ui.outlineBtn(this, "拨打", v -> Ui.dial(this, phone));
            LinearLayout.LayoutParams lp = Ui.weight1();
            lp.rightMargin = Ui.dp(this, 6);
            actions.addView(bDial, lp);
        }
        if (isPoolTab) {
            Button bClaim = Ui.primaryBtn(this, "领取", v -> claimCustomer(id));
            actions.addView(bClaim, Ui.weight1());
        } else {
            Button bFollow = Ui.primaryBtn(this, "写跟进", v -> Ui.showFollowUpDialog(this, store, id, name, () -> loadCustomers(1, false)));
            actions.addView(bFollow, Ui.weight1());
        }
        card.addView(actions);
        return card;
    }

    private void claimCustomer(int id) {
        new Thread(() -> {
            Api.Result r = Api.claim(store.server(), store.token(), id);
            runOnUiThread(() -> {
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                Ui.toast(this, r.ok() ? "领取成功" : "领取失败：" + r.message);
                if (r.ok()) loadCustomers(1, false);
            });
        }).start();
    }

    private void openCustomerDetail(int id) {
        Intent i = new Intent(this, CustomerDetailActivity.class);
        i.putExtra(CustomerDetailActivity.EXTRA_ID, id);
        startActivity(i);
    }

    // =========================================================================
    // Tab 2: 提醒中心
    // =========================================================================
    private LinearLayout buildRemindersTab() {
        LinearLayout wrap = new LinearLayout(this);
        wrap.setOrientation(LinearLayout.VERTICAL);

        LinearLayout seg = new LinearLayout(this);
        seg.setOrientation(LinearLayout.HORIZONTAL);
        seg.setPadding(Ui.dp(this, 14), Ui.dp(this, 10), Ui.dp(this, 14), Ui.dp(this, 6));
        btnRemToday = Ui.outlineBtn(this, "今日待跟进", v -> { remMode = 0; renderReminders(); });
        btnRemOverdue = Ui.outlineBtn(this, "已逾期", v -> { remMode = 1; renderReminders(); });
        btnRemStalled = Ui.outlineBtn(this, "回收预警", v -> { remMode = 2; renderReminders(); });
        LinearLayout.LayoutParams lp1 = Ui.weight1(); lp1.rightMargin = Ui.dp(this, 6);
        LinearLayout.LayoutParams lp2 = Ui.weight1(); lp2.rightMargin = Ui.dp(this, 6);
        seg.addView(btnRemToday, lp1);
        seg.addView(btnRemOverdue, lp2);
        seg.addView(btnRemStalled, Ui.weight1());
        wrap.addView(seg);

        ScrollView sv = new ScrollView(this);
        remList = new LinearLayout(this);
        remList.setOrientation(LinearLayout.VERTICAL);
        remList.setPadding(Ui.dp(this, 14), Ui.dp(this, 4), Ui.dp(this, 14), Ui.dp(this, 24));
        sv.addView(remList);
        wrap.addView(sv, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f));
        return wrap;
    }

    private void loadReminders() {
        if (lastReminders == null) {
            remList.removeAllViews();
            remList.addView(Ui.emptyView(this, "加载中…"));
        }
        new Thread(() -> {
            Api.Result r = Api.reminders(store.server(), store.token());
            runOnUiThread(() -> {
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                if (!r.ok() || r.json == null) {
                    remList.removeAllViews();
                    remList.addView(Ui.errorView(this, "加载失败：" + r.message));
                    return;
                }
                lastReminders = r.json;
                int due = r.json.optJSONObject("due_today") != null ? r.json.optJSONObject("due_today").optInt("total", 0) : 0;
                int over = r.json.optJSONObject("overdue") != null ? r.json.optJSONObject("overdue").optInt("total", 0) : 0;
                updateReminderBadge(due + over);
                renderReminders();
            });
        }).start();
    }

    private void renderReminders() {
        styleSegment(btnRemToday, remMode == 0);
        styleSegment(btnRemOverdue, remMode == 1);
        styleSegment(btnRemStalled, remMode == 2);
        remList.removeAllViews();
        if (lastReminders == null) return;

        String key = remMode == 0 ? "due_today" : (remMode == 1 ? "overdue" : "stalled");
        JSONObject group = lastReminders.optJSONObject(key);
        JSONArray items = group == null ? null : group.optJSONArray("items");
        int dueN = lastReminders.optJSONObject("due_today") == null ? 0 : lastReminders.optJSONObject("due_today").optInt("total", 0);
        int overN = lastReminders.optJSONObject("overdue") == null ? 0 : lastReminders.optJSONObject("overdue").optInt("total", 0);
        int stN = lastReminders.optJSONObject("stalled") == null ? 0 : lastReminders.optJSONObject("stalled").optInt("total", 0);
        btnRemToday.setText("今日 (" + dueN + ")");
        btnRemOverdue.setText("逾期 (" + overN + ")");
        btnRemStalled.setText("预警 (" + stN + ")");

        if (items == null || items.length() == 0) {
            remList.addView(Ui.emptyView(this, "当前分类暂无提醒"));
            return;
        }
        for (int i = 0; i < items.length(); i++) {
            JSONObject c = items.optJSONObject(i);
            if (c == null) continue;
            final int id = c.optInt("id", 0);
            final String name = c.optString("name", "");
            final String phone = c.optString("phone", "");
            LinearLayout card = Ui.card(this);
            card.setOnClickListener(v -> openCustomerDetail(id));
            LinearLayout head = new LinearLayout(this);
            head.setOrientation(LinearLayout.HORIZONTAL);
            head.setGravity(Gravity.CENTER_VERTICAL);
            head.addView(Ui.title(this, name, 15), Ui.weight1());
            if (remMode == 2) {
                int left = c.optInt("days_left", 0);
                head.addView(Ui.badge(this, left <= 0 ? "即将回收" : "剩 " + left + " 天",
                        left <= 0 ? Ui.DANGER : Ui.WARNING, left <= 0 ? Ui.DANGER_SOFT : Ui.WARNING_SOFT, 0));
            } else {
                String t = Ui.shortTime(c.optString("next_follow_at", ""));
                head.addView(Ui.badge(this, t, remMode == 1 ? Ui.DANGER : Ui.PRIMARY,
                        remMode == 1 ? Ui.DANGER_SOFT : Ui.PRIMARY_SOFT, 0));
            }
            card.addView(head);
            String desc = "跟进人：" + c.optString("owner_name", "—");
            if (remMode == 2) desc += " · 已 " + c.optInt("no_follow_days", 0) + " 天未跟进";
            else if (!phone.isEmpty() && !"null".equals(phone)) desc += " · " + phone;
            TextView tv = Ui.text(this, desc, 13, Ui.TEXT_SUB);
            tv.setPadding(0, Ui.dp(this, 4), 0, Ui.dp(this, 8));
            card.addView(tv);

            LinearLayout acts = new LinearLayout(this);
            acts.setOrientation(LinearLayout.HORIZONTAL);
            if (!phone.isEmpty() && !"null".equals(phone)) {
                Button bd = Ui.outlineBtn(this, "拨打", v -> Ui.dial(this, phone));
                LinearLayout.LayoutParams lp = Ui.weight1(); lp.rightMargin = Ui.dp(this, 6);
                acts.addView(bd, lp);
            }
            acts.addView(Ui.primaryBtn(this, "写跟进", v -> Ui.showFollowUpDialog(this, store, id, name, this::loadReminders)), Ui.weight1());
            card.addView(acts);
            remList.addView(card, Ui.cardLp(this));
        }
    }

    // =========================================================================
    // Tab 3: 录音（本地待传/重试队列 + 云端录音/播放/AI分析）
    // =========================================================================
    private LinearLayout buildRecordingsTab() {
        LinearLayout wrap = new LinearLayout(this);
        wrap.setOrientation(LinearLayout.VERTICAL);
        ScrollView sv = new ScrollView(this);
        LinearLayout body = new LinearLayout(this);
        body.setOrientation(LinearLayout.VERTICAL);
        body.setPadding(Ui.dp(this, 14), Ui.dp(this, 12), Ui.dp(this, 14), Ui.dp(this, 24));

        recLocalBox = new LinearLayout(this);
        recLocalBox.setOrientation(LinearLayout.VERTICAL);
        body.addView(recLocalBox);

        recCloudBox = new LinearLayout(this);
        recCloudBox.setOrientation(LinearLayout.VERTICAL);
        body.addView(recCloudBox);

        sv.addView(body);
        wrap.addView(sv, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.MATCH_PARENT));
        return wrap;
    }

    private void renderLocalQueue() {
        recLocalBox.removeAllViews();
        List<JSONObject> queue = store.pendingList();
        if (queue.isEmpty()) return;

        LinearLayout card = Ui.card(this);
        LinearLayout head = new LinearLayout(this);
        head.setOrientation(LinearLayout.HORIZONTAL);
        head.setGravity(Gravity.CENTER_VERTICAL);
        head.addView(Ui.title(this, "待重试队列（" + queue.size() + "）", 15), Ui.weight1());
        Button bRetryAll = Ui.primaryBtn(this, "全部重试", v -> {
            if (!store.enabled()) {
                store.setEnabled(true);
            }
            UploadService.triggerRetry(this);
            Ui.toast(this, "已触发重试，请稍候刷新");
        });
        bRetryAll.setTextSize(12);
        bRetryAll.setMinHeight(Ui.dp(this, 30));
        bRetryAll.setPadding(Ui.dp(this, 10), Ui.dp(this, 4), Ui.dp(this, 10), Ui.dp(this, 4));
        head.addView(bRetryAll);
        card.addView(head);

        for (JSONObject item : queue) {
            card.addView(Ui.divider(this));
            String key = item.optString("key", "");
            String name = item.optString("name", "");
            int fails = item.optInt("fails", 0);
            String err = item.optString("error", "");
            card.addView(Ui.text(this, name, 13, Ui.TEXT_MAIN));
            card.addView(Ui.text(this, "失败 " + fails + " 次 · " + err, 12, Ui.DANGER));
            LinearLayout acts = new LinearLayout(this);
            acts.setOrientation(LinearLayout.HORIZONTAL);
            acts.setPadding(0, Ui.dp(this, 6), 0, 0);
            Button bOne = Ui.outlineBtn(this, "重试", v -> {
                store.resetPendingRetry(key);
                UploadService.triggerRetry(this);
                Ui.toast(this, "已加入立即重试");
            });
            LinearLayout.LayoutParams lp = Ui.weight1(); lp.rightMargin = Ui.dp(this, 6);
            acts.addView(bOne, lp);
            acts.addView(Ui.dangerBtn(this, "忽略", v -> {
                store.removePending(key);
                renderLocalQueue();
            }), Ui.weight1());
            card.addView(acts);
        }
        recLocalBox.addView(card, Ui.cardLp(this));
    }

    private void loadRecordings(final int targetPage, final boolean append) {
        if (!append && recCloudBox.getChildCount() == 0) {
            recCloudBox.addView(Ui.emptyView(this, "加载中…"));
        }
        new Thread(() -> {
            Api.Result r = Api.listRecordings(store.server(), store.token(), "", targetPage);
            runOnUiThread(() -> {
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                if (btnRecMore != null) { recCloudBox.removeView(btnRecMore); btnRecMore = null; }
                if (!r.ok() || r.json == null) {
                    if (!append) {
                        recCloudBox.removeAllViews();
                        recCloudBox.addView(Ui.errorView(this, "加载失败：" + r.message));
                    }
                    return;
                }
                JSONArray items = r.json.optJSONArray("items");
                recPage = Math.max(1, r.json.optInt("page", targetPage));
                recPages = Math.max(1, r.json.optInt("pages", 1));
                if (!append) {
                    recCloudBox.removeAllViews();
                    TextView h = Ui.title(this, "云端通话录音（" + r.json.optInt("total", 0) + "）", 15);
                    h.setPadding(Ui.dp(this, 2), Ui.dp(this, 2), 0, Ui.dp(this, 8));
                    recCloudBox.addView(h);
                }
                if (!append && (items == null || items.length() == 0)) {
                    recCloudBox.addView(Ui.emptyView(this, "暂无云端录音记录"));
                    return;
                }
                if (items != null) {
                    for (int i = 0; i < items.length(); i++) {
                        JSONObject rec = items.optJSONObject(i);
                        if (rec != null) recCloudBox.addView(buildRecordingCard(rec), Ui.cardLp(this));
                    }
                }
                if (recPage < recPages) {
                    btnRecMore = Ui.outlineBtn(this, "加载更多", v -> loadRecordings(recPage + 1, true));
                    recCloudBox.addView(btnRecMore, Ui.cardLp(this));
                }
            });
        }).start();
    }

    private View buildRecordingCard(JSONObject rec) {
        final int id = rec.optInt("id", 0);
        String who = rec.optString("customer_name", "");
        String phone = rec.optString("phone", "");
        String status = rec.optString("status", "");
        String statusLabel = "completed".equals(status) ? "已分析"
                : ("failed".equals(status) ? "分析失败" : ("processing".equals(status) ? "处理中" : "已上传"));
        String dir = "inbound".equals(rec.optString("direction", "")) ? "呼入" : "呼出";

        LinearLayout card = Ui.card(this);
        card.setOnClickListener(v -> openRecordingDetail(id));
        LinearLayout head = new LinearLayout(this);
        head.setOrientation(LinearLayout.HORIZONTAL);
        head.setGravity(Gravity.CENTER_VERTICAL);
        String label = (!who.isEmpty() && !"null".equals(who) ? who : (phone.isEmpty() || "null".equals(phone) ? "未知号码" : phone));
        head.addView(Ui.title(this, label, 15), Ui.weight1());
        head.addView(Ui.statusBadge(this, status, statusLabel));
        card.addView(head);
        card.addView(Ui.text(this, dir + " · " + Ui.formatDuration(rec.optInt("duration", 0))
                + " · " + Ui.shortTime(rec.optString("call_time", "")), 12, Ui.TEXT_SUB));
        JSONObject analysis = rec.optJSONObject("analysis");
        if (analysis != null) {
            String summary = analysis.optString("summary", "");
            if (!summary.isEmpty()) {
                TextView tvSum = Ui.text(this, summary, 13, Ui.TEXT_MAIN);
                tvSum.setPadding(0, Ui.dp(this, 6), 0, 0);
                tvSum.setMaxLines(2);
                card.addView(tvSum);
            }
        }
        return card;
    }

    private void openRecordingDetail(int recId) {
        Ui.toast(this, "加载录音详情…");
        new Thread(() -> {
            Api.Result r = Api.recordingDetail(store.server(), store.token(), recId);
            runOnUiThread(() -> {
                if (r.status == 401) { Ui.handleAuthExpired(this, store); return; }
                if (!r.ok() || r.json == null || r.json.optJSONObject("recording") == null) {
                    Ui.toast(this, "加载失败：" + r.message);
                    return;
                }
                JSONObject rec = r.json.optJSONObject("recording");
                LinearLayout box = new LinearLayout(this);
                box.setOrientation(LinearLayout.VERTICAL);
                box.setPadding(Ui.dp(this, 18), Ui.dp(this, 10), Ui.dp(this, 18), Ui.dp(this, 6));

                box.addView(Ui.text(this, "号码：" + rec.optString("phone", "—")
                        + " · 时长：" + Ui.formatDuration(rec.optInt("duration", 0)), 13, Ui.TEXT_SUB));

                Button btnPlay = Ui.primaryBtn(this, "播放录音", null);
                btnPlay.setOnClickListener(v -> togglePlayAudio(btnPlay, recId));
                box.addView(btnPlay, Ui.btnLp(this));

                JSONObject analysis = rec.optJSONObject("analysis");
                if (analysis != null && !analysis.optString("summary", "").isEmpty()) {
                    TextView aTitle = Ui.title(this, "AI 摘要", 13);
                    aTitle.setPadding(0, Ui.dp(this, 10), 0, Ui.dp(this, 2));
                    box.addView(aTitle);
                    box.addView(Ui.text(this, analysis.optString("summary", ""), 13, Ui.TEXT_MAIN));
                }
                String tr = rec.optString("transcript", "");
                if (!tr.isEmpty() && !"null".equals(tr)) {
                    TextView tTitle = Ui.title(this, "转写文本", 13);
                    tTitle.setPadding(0, Ui.dp(this, 10), 0, Ui.dp(this, 2));
                    box.addView(tTitle);
                    box.addView(Ui.text(this, tr, 12, Ui.TEXT_SUB));
                }

                ScrollView sv = new ScrollView(this);
                sv.addView(box);
                new AlertDialog.Builder(this)
                        .setTitle("录音详情 #" + recId)
                        .setView(sv)
                        .setPositiveButton("关闭", (d, w) -> releasePlayer())
                        .setOnDismissListener(d -> releasePlayer())
                        .show();
            });
        }).start();
    }

    private void togglePlayAudio(Button btn, int recId) {
        if (mediaPlayer != null) {
            releasePlayer();
            btn.setText("播放录音");
            return;
        }
        try {
            btn.setText("缓冲中…");
            mediaPlayer = new MediaPlayer();
            mediaPlayer.setDataSource(Api.audioUrl(store.server(), store.token(), recId));
            mediaPlayer.setOnPreparedListener(mp -> {
                mp.start();
                btn.setText("停止播放");
            });
            mediaPlayer.setOnCompletionListener(mp -> {
                releasePlayer();
                btn.setText("播放录音");
            });
            mediaPlayer.setOnErrorListener((mp, what, extra) -> {
                releasePlayer();
                btn.setText("播放录音");
                Ui.toast(this, "播放失败（可能格式不支持或网络异常）");
                return true;
            });
            mediaPlayer.prepareAsync();
        } catch (Exception e) {
            releasePlayer();
            btn.setText("播放录音");
            Ui.toast(this, "播放失败：" + e.getMessage());
        }
    }

    private void releasePlayer() {
        if (mediaPlayer != null) {
            try { mediaPlayer.stop(); } catch (Exception ignored) { /* ignore */ }
            try { mediaPlayer.release(); } catch (Exception ignored) { /* ignore */ }
            mediaPlayer = null;
        }
    }

    // =========================================================================
    // Tab 4: 我的（设置 / 多品牌目录 / 电池优化 / 挂断提醒 / 改密 / 更新 / 退出）
    // =========================================================================
    private LinearLayout buildProfileTab() {
        LinearLayout wrap = new LinearLayout(this);
        wrap.setOrientation(LinearLayout.VERTICAL);
        ScrollView sv = new ScrollView(this);
        profileContainer = new LinearLayout(this);
        profileContainer.setOrientation(LinearLayout.VERTICAL);
        profileContainer.setPadding(Ui.dp(this, 14), Ui.dp(this, 12), Ui.dp(this, 14), Ui.dp(this, 24));
        sv.addView(profileContainer);
        wrap.addView(sv, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.MATCH_PARENT));
        return wrap;
    }

    private void loadProfileFromServer() {
        new Thread(() -> {
            Api.Result r = Api.profile(store.server(), store.token());
            if (r.status == 401) {
                runOnUiThread(() -> Ui.handleAuthExpired(this, store));
                return;
            }
            if (r.ok() && r.json != null) {
                JSONObject u = r.json.optJSONObject("user");
                if (u != null) {
                    store.saveProfile(u.optString("real_name", store.user()),
                            u.optString("role_name", ""), u.optString("department", ""));
                    runOnUiThread(this::renderProfile);
                }
            }
        }).start();
    }

    private void renderProfile() {
        profileContainer.removeAllViews();

        // 账号卡片
        LinearLayout userCard = Ui.card(this);
        userCard.addView(Ui.title(this, store.realName(), 18));
        String meta = store.user();
        if (!store.roleName().isEmpty()) meta += " · " + store.roleName();
        if (!store.department().isEmpty()) meta += " · " + store.department();
        userCard.addView(Ui.text(this, meta, 13, Ui.TEXT_SUB));
        userCard.addView(Ui.text(this, "服务器：" + store.server() + " · App v" + localVersionName(), 12, Ui.TEXT_MUTED));
        profileContainer.addView(userCard, Ui.cardLp(this));

        // 录音同步设置
        LinearLayout syncCard = Ui.card(this);
        syncCard.addView(Ui.cardTitle(this, "录音同步设置"));
        EditText etDir = Ui.edit(this, "录音目录", store.dir());
        LinearLayout dirRow = new LinearLayout(this);
        dirRow.setOrientation(LinearLayout.HORIZONTAL);
        dirRow.setGravity(Gravity.CENTER_VERTICAL);
        LinearLayout.LayoutParams dlp = Ui.weight1(); dlp.rightMargin = Ui.dp(this, 6);
        dirRow.addView(etDir, dlp);
        dirRow.addView(Ui.outlineBtn(this, "品牌预设", v -> Ui.showDirPresetDialog(this, etDir)));
        syncCard.addView(dirRow, Ui.fieldLp(this));

        syncCard.addView(Ui.primaryBtn(this, "保存录音目录", v -> {
            store.saveServer(store.server(), etDir.getText().toString().trim());
            Ui.toast(this, "已保存目录");
        }), Ui.btnLp(this));
        syncCard.addView(store.enabled()
                ? Ui.dangerBtn(this, "停止后台同步", v -> { toggleSync(); renderProfile(); })
                : Ui.primaryBtn(this, "开启后台同步", v -> { toggleSync(); renderProfile(); }), Ui.btnLp(this));
        syncCard.addView(Ui.outlineBtn(this, "授予「所有文件访问」权限" + (hasStorage() ? "（已授予）" : "（未授予）"), v -> askStorage()), Ui.btnLp(this));
        syncCard.addView(Ui.outlineBtn(this, "忽略电池优化（防后台被杀）", v -> askBatteryOpt()), Ui.btnLp(this));
        syncCard.addView(Ui.outlineBtn(this, (store.callEndPrompt() ? "关闭" : "开启") + "「挂断后提醒写跟进」", v -> toggleCallEndPrompt()), Ui.btnLp(this));
        syncCard.addView(Ui.outlineBtn(this, "查看运行日志", v -> showLogsDialog()), Ui.btnLp(this));
        profileContainer.addView(syncCard, Ui.cardLp(this));

        // 账号安全与维护
        LinearLayout secCard = Ui.card(this);
        secCard.addView(Ui.cardTitle(this, "账号与更新"));
        secCard.addView(Ui.outlineBtn(this, "修改登录密码", v -> showChangePasswordDialog()), Ui.btnLp(this));
        secCard.addView(Ui.outlineBtn(this, "检查 App 更新", v -> checkUpdate()), Ui.btnLp(this));
        secCard.addView(Ui.outlineBtn(this, "清空运行日志", v -> {
            store.clearLogs();
            Ui.toast(this, "日志已清空");
        }), Ui.btnLp(this));
        secCard.addView(Ui.dangerBtn(this, "退出登录", v -> doLogout()), Ui.btnLp(this));
        profileContainer.addView(secCard, Ui.cardLp(this));
    }

    private void toggleSync() {
        if (store.enabled()) {
            store.setEnabled(false);
            UploadService.stop(this);
            store.log("已停止同步");
        } else {
            if (!hasStorage()) {
                Ui.toast(this, "请先授予「所有文件访问」权限");
                askStorage();
                return;
            }
            store.setEnabled(true);
            UploadService.start(this);
        }
    }

    private void toggleCallEndPrompt() {
        if (store.callEndPrompt()) {
            store.setCallEndPrompt(false);
            Ui.toast(this, "已关闭挂断提醒");
            renderProfile();
            return;
        }
        if (checkSelfPermission(Manifest.permission.READ_PHONE_STATE) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.READ_PHONE_STATE}, 3);
            Ui.toast(this, "请允许读取电话状态权限后再点击开启");
            return;
        }
        store.setCallEndPrompt(true);
        Ui.toast(this, "已开启挂断后提醒写跟进");
        renderProfile();
    }

    private void askBatteryOpt() {
        try {
            if (Build.VERSION.SDK_INT >= 23) {
                PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
                if (pm != null && pm.isIgnoringBatteryOptimizations(getPackageName())) {
                    Ui.toast(this, "已处于电池无限制模式");
                    return;
                }
                startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS));
            }
        } catch (Exception e) {
            Ui.toast(this, "请在系统设置中将本 App 设为「无限制」");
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
        if (Build.VERSION.SDK_INT >= 30) return Environment.isExternalStorageManager();
        return checkSelfPermission(Manifest.permission.READ_EXTERNAL_STORAGE) == PackageManager.PERMISSION_GRANTED;
    }

    private void showLogsDialog() {
        ScrollView sv = new ScrollView(this);
        TextView tv = Ui.text(this, store.logs(), 11, Ui.TEXT_SUB);
        tv.setTypeface(Typeface.MONOSPACE);
        tv.setPadding(Ui.dp(this, 16), Ui.dp(this, 12), Ui.dp(this, 16), Ui.dp(this, 12));
        sv.addView(tv);
        new AlertDialog.Builder(this)
                .setTitle("运行日志")
                .setView(sv)
                .setPositiveButton("关闭", null)
                .show();
    }

    private void showChangePasswordDialog() {
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setPadding(Ui.dp(this, 16), Ui.dp(this, 10), Ui.dp(this, 16), Ui.dp(this, 4));
        EditText etOld = Ui.edit(this, "原密码", "");
        EditText etNew = Ui.edit(this, "新密码（至少 6 位）", "");
        EditText etConf = Ui.edit(this, "确认新密码", "");
        int pt = InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD;
        etOld.setInputType(pt); etNew.setInputType(pt); etConf.setInputType(pt);
        box.addView(etOld);
        box.addView(etNew, Ui.fieldLp(this));
        box.addView(etConf, Ui.fieldLp(this));
        new AlertDialog.Builder(this)
                .setTitle("修改登录密码")
                .setView(box)
                .setPositiveButton("保存", (d, w) -> {
                    String o = etOld.getText().toString();
                    String n = etNew.getText().toString();
                    String c = etConf.getText().toString();
                    new Thread(() -> {
                        Api.Result r = Api.changePassword(store.server(), store.token(), o, n, c);
                        runOnUiThread(() -> Ui.toast(this, r.ok() ? "密码已更新" : "修改失败：" + r.message));
                    }).start();
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void checkUpdate() {
        Ui.toast(this, "正在检查更新…");
        new Thread(() -> {
            Api.Result r = Api.appVersion(store.server());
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
                            .setMessage(notes.isEmpty() ? "点击立即更新将下载并覆盖升级。" : notes)
                            .setPositiveButton("立即更新", (d, w) -> {
                                try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(apkUrl))); }
                                catch (Exception e) { Ui.toast(this, "无法打开下载地址：" + e.getMessage()); }
                            })
                            .setNegativeButton("稍后", null)
                            .show();
                } else {
                    Ui.toast(this, "当前已是最新版本 v" + localVersionName());
                }
            });
        }).start();
    }

    private void doLogout() {
        new AlertDialog.Builder(this)
                .setTitle("退出登录")
                .setMessage("退出后会清空本地登录 Token 并停止自动同步。")
                .setPositiveButton("退出", (d, w) -> {
                    String server = store.server(), token = store.token();
                    store.setEnabled(false);
                    UploadService.stop(this);
                    new Thread(() -> Api.logout(server, token)).start();
                    Ui.handleAuthExpired(this, store, "已退出登录");
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private int localVersionCode() {
        try {
            PackageInfo pi = getPackageManager().getPackageInfo(getPackageName(), 0);
            return Build.VERSION.SDK_INT >= 28 ? (int) pi.getLongVersionCode() : pi.versionCode;
        } catch (Exception e) { return 1; }
    }

    private String localVersionName() {
        try {
            PackageInfo pi = getPackageManager().getPackageInfo(getPackageName(), 0);
            return pi.versionName == null ? "1.0.0" : pi.versionName;
        } catch (Exception e) { return "1.0.0"; }
    }
}
