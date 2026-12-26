package com.deshui.crmrec;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Bundle;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONArray;
import org.json.JSONObject;

/** 客户列表与快捷写跟进页（纯原生卡片式布局，零第三方依赖） */
public class CustomersActivity extends Activity {
    private static final int PRIMARY = Color.parseColor("#2563EB");
    private static final int BG = Color.parseColor("#F3F6FB");
    private static final int TEXT_MAIN = Color.parseColor("#0F172A");
    private static final int TEXT_SUB = Color.parseColor("#64748B");
    private static final int BORDER = Color.parseColor("#E2E8F0");

    private static final String[] QUICK_PHRASES = {
            "电话未接通", "已加微信", "已发产品资料", "客户再考虑", "约下次跟进", "意向明确"
    };

    private Store store;
    private EditText etKeyword;
    private TextView tvCount;
    private LinearLayout listContainer;
    private int page = 1;
    private int pages = 1;
    private boolean loadingMore = false;
    private Button loadMoreBtn;

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        store = new Store(this);

        LinearLayout page = new LinearLayout(this);
        page.setOrientation(LinearLayout.VERTICAL);
        page.setBackgroundColor(BG);

        // 顶部栏
        LinearLayout topBar = new LinearLayout(this);
        topBar.setOrientation(LinearLayout.HORIZONTAL);
        topBar.setGravity(Gravity.CENTER_VERTICAL);
        topBar.setPadding(dp(16), dp(12), dp(16), dp(10));
        topBar.setBackgroundColor(Color.WHITE);

        TextView title = new TextView(this);
        title.setText("客户列表");
        title.setTextSize(18);
        title.setTextColor(TEXT_MAIN);
        title.setTypeface(Typeface.DEFAULT_BOLD);
        topBar.addView(title, new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f));

        tvCount = new TextView(this);
        tvCount.setText("");
        tvCount.setTextSize(12);
        tvCount.setTextColor(TEXT_SUB);
        tvCount.setPadding(0, 0, dp(10), 0);
        topBar.addView(tvCount);

        Button btnBack = outlineBtn("返回", v -> finish());
        topBar.addView(btnBack);
        page.addView(topBar);

        // 搜索栏
        LinearLayout searchBar = new LinearLayout(this);
        searchBar.setOrientation(LinearLayout.HORIZONTAL);
        searchBar.setGravity(Gravity.CENTER_VERTICAL);
        searchBar.setPadding(dp(16), dp(10), dp(16), dp(8));

        etKeyword = new EditText(this);
        etKeyword.setHint("搜索姓名 / 电话 / 公司");
        etKeyword.setSingleLine(true);
        etKeyword.setTextSize(14);
        etKeyword.setTextColor(TEXT_MAIN);
        etKeyword.setPadding(dp(12), dp(9), dp(12), dp(9));
        etKeyword.setBackground(roundRect(Color.WHITE, 8, BORDER, 1));
        LinearLayout.LayoutParams skLp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
        skLp.rightMargin = dp(8);
        searchBar.addView(etKeyword, skLp);

        Button btnSearch = primaryBtn("查询", v -> loadCustomers());
        searchBar.addView(btnSearch);
        page.addView(searchBar);

        // 列表滚动区
        ScrollView sv = new ScrollView(this);
        listContainer = new LinearLayout(this);
        listContainer.setOrientation(LinearLayout.VERTICAL);
        listContainer.setPadding(dp(16), dp(4), dp(16), dp(24));
        sv.addView(listContainer);
        page.addView(sv, new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, 0, 1f));

        setContentView(page);
        loadCustomers();
    }

    private void loadCustomers() {
        loadPage(1, false);
    }

    private void loadMore() {
        if (loadingMore || page >= pages) {
            return;
        }
        loadPage(page + 1, true);
    }

    private void loadPage(final int targetPage, final boolean append) {
        String server = store.server();
        String token = store.token();
        if (server.isEmpty() || token.isEmpty()) {
            toast("请先在首页登录");
            return;
        }
        final String kw = etKeyword.getText().toString().trim();
        if (append) {
            loadingMore = true;
        } else {
            tvCount.setText("加载中…");
        }
        new Thread(() -> {
            Api.Result r = Api.listCustomers(server, token, kw, targetPage);
            runOnUiThread(() -> {
                loadingMore = false;
                if (loadMoreBtn != null) {
                    listContainer.removeView(loadMoreBtn);
                    loadMoreBtn = null;
                }
                if (!r.ok()) {
                    if (append) {
                        toast("加载失败：" + r.message);
                        return;
                    }
                    listContainer.removeAllViews();
                    tvCount.setText("");
                    TextView err = new TextView(this);
                    err.setText("加载失败：" + r.message);
                    err.setTextColor(Color.parseColor("#DC2626"));
                    err.setPadding(dp(8), dp(20), dp(8), dp(20));
                    listContainer.addView(err);
                    return;
                }
                JSONArray items = r.json.optJSONArray("items");
                if (items == null) {
                    items = r.json.optJSONArray("customers");
                }
                int total = r.json.optInt("total", items == null ? 0 : items.length());
                page = Math.max(1, r.json.optInt("page", targetPage));
                pages = Math.max(1, r.json.optInt("pages", 1));
                if (!append) {
                    listContainer.removeAllViews();
                }
                tvCount.setText("共 " + total + " 条");
                if (!append && (items == null || items.length() == 0)) {
                    TextView empty = new TextView(this);
                    empty.setText("暂无符合条件的客户");
                    empty.setTextColor(TEXT_SUB);
                    empty.setGravity(Gravity.CENTER);
                    empty.setPadding(0, dp(40), 0, dp(40));
                    listContainer.addView(empty);
                    return;
                }
                if (items != null) {
                    for (int i = 0; i < items.length(); i++) {
                        JSONObject obj = items.optJSONObject(i);
                        if (obj != null) {
                            listContainer.addView(buildItemCard(obj), cardLp());
                        }
                    }
                }
                if (page < pages) {
                    loadMoreBtn = outlineBtn("加载更多", v -> loadMore());
                    listContainer.addView(loadMoreBtn, cardLp());
                }
            });
        }).start();
    }

    private View buildItemCard(JSONObject c) {
        final int id = c.optInt("id", 0);
        final String name = c.optString("name", "未命名客户");
        final String phone = c.optString("phone", "");
        final String company = c.optString("company", "");
        final String status = c.optString("status_label", c.optString("status", ""));
        final String nextFollow = c.optString("next_follow_at", "");

        LinearLayout card = new LinearLayout(this);
        card.setOrientation(LinearLayout.VERTICAL);
        card.setPadding(dp(14), dp(12), dp(14), dp(12));
        card.setBackground(roundRect(Color.WHITE, 12, BORDER, 1));

        LinearLayout head = new LinearLayout(this);
        head.setOrientation(LinearLayout.HORIZONTAL);
        head.setGravity(Gravity.CENTER_VERTICAL);

        TextView tvName = new TextView(this);
        tvName.setText(name);
        tvName.setTextSize(15);
        tvName.setTextColor(TEXT_MAIN);
        tvName.setTypeface(Typeface.DEFAULT_BOLD);
        head.addView(tvName, new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f));

        if (!status.isEmpty()) {
            TextView badge = new TextView(this);
            badge.setText(status);
            badge.setTextSize(11);
            badge.setTextColor(PRIMARY);
            badge.setPadding(dp(8), dp(2), dp(8), dp(2));
            badge.setBackground(roundRect(Color.parseColor("#EFF6FF"), 999, Color.parseColor("#BFDBFE"), 1));
            head.addView(badge);
        }
        card.addView(head);

        StringBuilder sub = new StringBuilder();
        if (!company.isEmpty()) sub.append(company).append(" · ");
        sub.append(phone.isEmpty() ? "无电话" : phone);
        if (!nextFollow.isEmpty() && !"null".equals(nextFollow)) {
            sub.append("\n下次跟进：").append(nextFollow.length() > 16 ? nextFollow.substring(0, 16) : nextFollow);
        }
        TextView tvSub = new TextView(this);
        tvSub.setText(sub.toString());
        tvSub.setTextSize(13);
        tvSub.setTextColor(TEXT_SUB);
        tvSub.setPadding(0, dp(4), 0, dp(10));
        card.addView(tvSub);

        LinearLayout actions = new LinearLayout(this);
        actions.setOrientation(LinearLayout.HORIZONTAL);
        if (!phone.isEmpty()) {
            Button btnDial = outlineBtn("拨打电话", v -> {
                try {
                    startActivity(new Intent(Intent.ACTION_DIAL, Uri.parse("tel:" + phone)));
                } catch (Exception e) {
                    toast("无法拉起拨号：" + e.getMessage());
                }
            });
            LinearLayout.LayoutParams dlp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
            dlp.rightMargin = dp(8);
            actions.addView(btnDial, dlp);
        }
        Button btnFollow = primaryBtn("写跟进", v -> showFollowDialog(id, name));
        actions.addView(btnFollow, new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f));
        card.addView(actions);

        return card;
    }

    private void showFollowDialog(int customerId, String customerName) {
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setPadding(dp(18), dp(12), dp(18), dp(6));

        EditText etContent = new EditText(this);
        etContent.setHint("记录本次沟通要点（至少 2 个字）");
        etContent.setMinLines(3);
        etContent.setGravity(Gravity.TOP | Gravity.START);
        etContent.setTextSize(14);
        etContent.setPadding(dp(10), dp(10), dp(10), dp(10));
        etContent.setBackground(roundRect(Color.parseColor("#F8FAFC"), 8, BORDER, 1));

        // 快捷话术（2 行 × 3 个）
        LinearLayout row1 = new LinearLayout(this);
        LinearLayout row2 = new LinearLayout(this);
        row1.setOrientation(LinearLayout.HORIZONTAL);
        row2.setOrientation(LinearLayout.HORIZONTAL);
        for (int i = 0; i < QUICK_PHRASES.length; i++) {
            final String phrase = QUICK_PHRASES[i];
            Button chip = outlineBtn(phrase, v -> {
                String cur = etContent.getText().toString().trim();
                etContent.setText(cur.isEmpty() ? phrase : cur + "；" + phrase);
                etContent.setSelection(etContent.getText().length());
            });
            chip.setTextSize(11);
            chip.setPadding(dp(6), dp(4), dp(6), dp(4));
            LinearLayout.LayoutParams clp = new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f);
            clp.rightMargin = dp(4);
            clp.bottomMargin = dp(6);
            (i < 3 ? row1 : row2).addView(chip, clp);
        }
        box.addView(row1);
        box.addView(row2);
        box.addView(etContent);

        new AlertDialog.Builder(this)
                .setTitle("写跟进 · " + customerName)
                .setView(box)
                .setPositiveButton("保存", (d, w) -> {
                    String content = etContent.getText().toString().trim();
                    if (content.length() < 2) {
                        toast("跟进内容至少 2 个字");
                        return;
                    }
                    new Thread(() -> {
                        Api.Result r = Api.addFollowUp(store.server(), store.token(), customerId, content, "电话");
                        runOnUiThread(() -> {
                            if (r.ok()) {
                                toast("跟进已保存");
                                loadCustomers();
                            } else {
                                toast("保存失败：" + r.message);
                            }
                        });
                    }).start();
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private LinearLayout.LayoutParams cardLp() {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        lp.bottomMargin = dp(10);
        return lp;
    }

    private Button primaryBtn(String label, View.OnClickListener l) {
        Button bt = new Button(this);
        bt.setText(label);
        bt.setAllCaps(false);
        bt.setTextColor(Color.WHITE);
        bt.setTextSize(13);
        bt.setBackground(roundRect(PRIMARY, 8, PRIMARY, 0));
        bt.setPadding(dp(14), dp(8), dp(14), dp(8));
        bt.setOnClickListener(l);
        return bt;
    }

    private Button outlineBtn(String label, View.OnClickListener l) {
        Button bt = new Button(this);
        bt.setText(label);
        bt.setAllCaps(false);
        bt.setTextColor(TEXT_MAIN);
        bt.setTextSize(13);
        bt.setBackground(roundRect(Color.WHITE, 8, BORDER, 1));
        bt.setPadding(dp(12), dp(8), dp(12), dp(8));
        bt.setOnClickListener(l);
        return bt;
    }

    private GradientDrawable roundRect(int fill, int radiusDp, int strokeColor, int strokeDp) {
        GradientDrawable d = new GradientDrawable();
        d.setColor(fill);
        d.setCornerRadius(dp(radiusDp));
        if (strokeDp > 0) d.setStroke(dp(strokeDp), strokeColor);
        return d;
    }

    private void toast(String s) {
        Toast.makeText(this, s, Toast.LENGTH_SHORT).show();
    }

    private int dp(int v) {
        return (int) (v * getResources().getDisplayMetrics().density);
    }
}
