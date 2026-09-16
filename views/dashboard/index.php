<?php
/**
 * 工作台
 */
$maxSource = 0;
foreach ($sourceStats as $s) {
    $maxSource = max($maxSource, (int) $s['total']);
}
?>
<div class="page-head">
    <h1>工作台</h1>
    <span class="sub">你好，<?= e($authUser['real_name']) ?>，当前数据范围：<?= e($scopeLabel ?? \App\Support\Acl::scopeLabel()) ?></span>
    <div class="spacer"></div>
    <?php if (\App\Support\Acl::can('customer.create')): ?>
        <a class="btn btn-primary" href="<?= e(url('/customers/create')) ?>">+ 录入客资</a>
    <?php endif; ?>
    <a class="btn" href="<?= e(url('/customers', ['next_to' => today(), 'sort' => 'next_asc'])) ?>">待跟进清单</a>
</div>

<div class="grid grid-5" style="margin-bottom:18px">
    <div class="stat blue">
        <div class="accent"></div>
        <div class="label">客资总量</div>
        <div class="value"><?= (int) $total ?></div>
        <div class="hint">本月新增 <?= (int) $monthCreated ?> 条</div>
    </div>
    <div class="stat violet">
        <div class="accent"></div>
        <div class="label">今日新增</div>
        <div class="value"><?= (int) $todayCreated ?></div>
        <div class="hint">公海池现有 <?= (int) $poolCount ?> 条</div>
    </div>
    <div class="stat amber">
        <div class="accent"></div>
        <div class="label">待跟进</div>
        <div class="value"><?= (int) $pendingFollow ?></div>
        <div class="hint">已到计划跟进时间</div>
    </div>
    <div class="stat green">
        <div class="accent"></div>
        <div class="label">已成交</div>
        <div class="value"><?= (int) ($statusSummary['deal'] ?? 0) ?></div>
        <div class="hint">意向客户 <?= (int) ($statusSummary['intent'] ?? 0) ?> 条</div>
    </div>
    <div class="stat slate">
        <div class="accent"></div>
        <div class="label">跟进记录</div>
        <div class="value"><?= (int) $todayFollowUps ?></div>
        <div class="hint">今日 · 本周 <?= (int) $weekFollowUps ?> 条 · 我 <?= (int) $myTodayFollowUps ?> 条</div>
    </div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card">
            <div class="card-head">
                <span>客户状态分布</span>
                <div class="spacer"></div>
                <a class="btn btn-sm" href="<?= e(url('/reports')) ?>">查看报表</a>
            </div>
            <div class="card-body">
                <?php if ($total <= 0): ?>
                    <div class="text-muted">暂无数据</div>
                <?php else: ?>
                    <div class="funnel">
                        <?php foreach ($statusSummary as $status => $count): ?>
                            <?php $label = config('business.statuses.' . $status . '.label', $status); ?>
                            <div class="row">
                                <div class="name"><?= e($label) ?></div>
                                <div class="bar"><i style="width: <?= $total > 0 ? round($count / $total * 100, 1) : 0 ?>%"></i></div>
                                <div class="num"><?= (int) $count ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <span>今日待跟进</span>
                <div class="spacer"></div>
                <a class="btn btn-sm" href="<?= e(url('/customers', ['next_to' => today(), 'sort' => 'next_asc'])) ?>">全部</a>
            </div>
            <div class="card-body tight">
                <?php if (!$myPending): ?>
                    <div class="empty"><div class="big">✅</div>暂无待跟进客资</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                            <tr>
                                <th>客户</th>
                                <th>状态</th>
                                <th>优先级</th>
                                <th>计划跟进</th>
                                <th>最近跟进</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($myPending as $row): ?>
                                <tr>
                                    <td>
                                        <div class="cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                        <div class="cell-sub"><?= e($row['company'] ?: $row['phone']) ?></div>
                                    </td>
                                    <td><?= badge('statuses', $row['status']) ?></td>
                                    <td><?= badge('priorities', $row['priority']) ?></td>
                                    <td class="nowrap <?= is_overdue($row['next_follow_at']) ? 'text-danger' : '' ?>">
                                        <?= e(substr((string) $row['next_follow_at'], 0, 16)) ?>
                                    </td>
                                    <td class="nowrap text-muted"><?= e(human_time($row['last_follow_at'])) ?></td>
                                    <td><a class="btn btn-sm btn-ghost" href="<?= e(url('/customers/' . $row['id'])) ?>">跟进</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <span>最近跟进动态</span>
                <div class="spacer"></div>
                <a class="btn btn-sm" href="<?= e(url('/followups')) ?>">全部记录</a>
            </div>
            <div class="card-body">
                <?php if (!$recentFollowUps): ?>
                    <div class="empty"><div class="big">📝</div>还没有跟进记录</div>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($recentFollowUps as $f): ?>
                            <div class="item">
                                <div class="head">
                                    <span class="who"><?= e($f['user_name'] ?? '—') ?></span>
                                    <span>跟进</span>
                                    <a href="<?= e(url('/customers/' . $f['customer_id'])) ?>"><?= e($f['customer_name']) ?></a>
                                    <span class="tag"><?= e($f['follow_type'] ?: '跟进') ?></span>
                                    <?php if ($f['status_after']): ?><?= badge('statuses', $f['status_after']) ?><?php endif; ?>
                                    <div class="spacer"></div>
                                    <span class="when"><?= e(human_time($f['follow_at'])) ?></span>
                                </div>
                                <div class="body"><?= e(str_limit($f['content'], 90)) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-head"><span>未跟进预警</span><div class="spacer"></div><span class="tag">超过 <?= (int) $stalledDays ?> 天</span></div>
            <div class="card-body tight">
                <?php if (!$stalled): ?>
                    <div class="empty" style="padding:32px">全部客资均在有效跟进中 👍</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <tbody>
                            <?php foreach ($stalled as $row): ?>
                                <tr>
                                    <td>
                                        <div class="cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                        <div class="cell-sub">跟进人：<?= e($row['owner_name'] ?? '—') ?> · 新增于 <?= e(substr((string) $row['created_at'], 0, 10)) ?></div>
                                    </td>
                                    <td class="nowrap text-danger">
                                        <?= days_since($row['last_follow_at'] ?? $row['assigned_at'] ?? $row['created_at']) ?> 天未跟进
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><span>渠道来源分布</span></div>
            <div class="card-body">
                <?php if (!$sourceStats): ?>
                    <div class="text-muted">暂无数据</div>
                <?php else: ?>
                    <?php foreach ($sourceStats as $s): ?>
                        <div class="row" style="display:flex;align-items:center;gap:10px;padding:5px 0">
                            <div style="width:82px;font-size:13px;color:#64748b"><?= e($s['grp'] ?: '未填写') ?></div>
                            <div class="bar" style="flex:1;height:8px;background:#f1f5f9;border-radius:99px;overflow:hidden">
                                <i style="display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#a8c7fa,#1a73e8);width:<?= $maxSource > 0 ? round((int) $s['total'] / $maxSource * 100) : 0 ?>%"></i>
                            </div>
                            <div class="mono" style="width:40px;text-align:right;font-weight:600"><?= (int) $s['total'] ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><span>员工客资负载</span></div>
            <div class="card-body">
                <?php if (!$ownerStats): ?>
                    <div class="text-muted">暂无数据</div>
                <?php else: ?>
                    <div class="kv-list">
                        <?php foreach ($ownerStats as $o): ?>
                            <div class="kv">
                                <span class="k">
                                    <?= e($o['real_name']) ?>
                                    <?php if ($o['department_name']): ?>
                                        <span class="text-muted" style="font-size:12px">· <?= e($o['department_name']) ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="v"><?= (int) $o['total'] ?> 条 <span class="text-muted" style="font-weight:400">/ 跟进中 <?= (int) $o['active'] ?></span></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
