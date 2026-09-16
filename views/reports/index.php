<?php
/**
 * 统计报表
 */
$baseQuery = query_string($filters);
$maxTrend = 1;
foreach ($trend as $t) {
    $maxTrend = max($maxTrend, (int) $t['created'], (int) $t['deal']);
}
$intentMap = [];
foreach ($intentStats as $s) { $intentMap[(string) $s['grp']] = (int) $s['total']; }
$priorityMap = [];
foreach ($priorityStats as $s) { $priorityMap[(string) $s['grp']] = (int) $s['total']; }
$maxSource = 1;
foreach ($sourceStats as $s) { $maxSource = max($maxSource, (int) $s['total']); }
?>
<div class="page-head" data-list-head>
    <h1>统计报表</h1>
    <span class="sub">统计区间 <?= e($range['from']) ?> ~ <?= e($range['to']) ?> · 数据范围 <?= e(\App\Support\Acl::scopeLabel()) ?></span>
    <div class="spacer"></div>
    <?php if (\App\Support\Acl::can('customer.export')): ?>
        <a class="btn" href="<?= e(url('/reports/export', $baseQuery)) ?>">导出业绩报表</a>
    <?php endif; ?>
</div>

<form class="filter-bar" method="get" action="<?= e(url('/reports')) ?>" data-autosubmit>
    <div class="f-item">
        <label>开始日期</label>
        <input type="date" name="created_from" value="<?= e($range['from']) ?>">
    </div>
    <div class="f-item">
        <label>结束日期</label>
        <input type="date" name="created_to" value="<?= e($range['to']) ?>">
    </div>
    <div class="f-item">
        <label>跟进人</label>
        <select name="assigned_to">
            <option value="">全部</option>
            <?php foreach ($users as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['assigned_to'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>部门</label>
        <select name="department_id">
            <option value="">全部</option>
            <?php foreach ($departments as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>渠道来源</label>
        <select name="source">
            <option value="">全部</option>
            <?php foreach ($channels as $channel): ?>
                <option value="<?= e($channel) ?>" <?= ($filters['source'] ?? '') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>客户意向</label>
        <select name="intent">
            <option value="">全部</option>
            <?php foreach ($intents as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['intent'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-actions">
        <button class="btn btn-primary" type="submit">生成报表</button>
        <a class="btn" href="<?= e(url('/reports')) ?>">重置</a>
    </div>
</form>

<div data-list-results>
<div class="grid grid-5" style="margin-bottom:18px">
    <div class="stat blue"><div class="accent"></div><div class="label">客资总量</div><div class="value"><?= (int) $total ?></div><div class="hint">区间新增 <?= (int) $createdInRange ?> 条</div></div>
    <div class="stat green"><div class="accent"></div><div class="label">已成交</div><div class="value"><?= (int) $dealCount ?></div><div class="hint">转化率 <?= e($conversion) ?>%</div></div>
    <div class="stat violet"><div class="accent"></div><div class="label">意向客户</div><div class="value"><?= (int) ($statusSummary['intent'] ?? 0) ?></div><div class="hint">距成交一步之遥</div></div>
    <div class="stat red"><div class="accent"></div><div class="label">无效 / 流失</div><div class="value"><?= (int) $invalidCount ?></div><div class="hint">占比 <?= e($invalidRate) ?>%</div></div>
    <div class="stat slate"><div class="accent"></div><div class="label">跟进记录</div><div class="value"><?= (int) $followTotal ?></div><div class="hint">区间内跟进总量</div></div>
</div>

<div class="card">
    <div class="card-head">
        <span>新增 / 成交趋势</span>
        <div class="spacer"></div>
        <span class="tag"><span style="display:inline-block;width:8px;height:8px;background:#93c5fd;border-radius:2px"></span> 新增</span>
        <span class="tag"><span style="display:inline-block;width:8px;height:8px;background:#2563eb;border-radius:2px"></span> 成交</span>
    </div>
    <div class="card-body">
        <?php if (count($trend) > 60): ?>
            <div class="text-muted">区间过长（<?= count($trend) ?> 天），仅展示最近 60 天趋势，请缩小查询区间查看细节。</div>
            <?php $trend = array_slice($trend, -60); ?>
        <?php endif; ?>
        <?php
        $hasTrend = false;
        foreach ($trend as $t) {
            if ((int) $t['created'] > 0 || (int) $t['deal'] > 0) { $hasTrend = true; break; }
        }
        ?>
        <?php if (!$trend || !$hasTrend): ?>
            <div class="empty" style="padding:34px">
                <div class="big">📈</div>统计区间内暂无新增或成交记录，可调整日期范围查看
            </div>
        <?php else: ?>
            <div class="bar-chart">
                <?php foreach ($trend as $t): ?>
                    <?php
                    $h1 = round((int) $t['created'] / $maxTrend * 100);
                    $h2 = round((int) $t['deal'] / $maxTrend * 100);
                    ?>
                    <div class="col" title="<?= e($t['date']) ?>：新增 <?= (int) $t['created'] ?>，成交 <?= (int) $t['deal'] ?>">
                        <div class="stack">
                            <div class="b2" style="height:<?= $h2 ?>%"></div>
                            <div class="b1" style="height:<?= $h1 ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="flex" style="justify-content:space-between;font-size:11px;color:#94a3b8;margin-top:6px">
                <span><?= e($trend[0]['date']) ?></span>
                <span><?= e(end($trend)['date']) ?></span>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><span>状态分布</span></div>
        <div class="card-body">
            <div class="funnel">
                <?php foreach ($statusSummary as $status => $count): ?>
                    <div class="row">
                        <div class="name"><?= e(config('business.statuses.' . $status . '.label', $status)) ?></div>
                        <div class="bar"><i style="width: <?= $total > 0 ? round($count / $total * 100, 1) : 0 ?>%"></i></div>
                        <div class="num"><?= (int) $count ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><span>渠道来源分析</span></div>
        <div class="card-body">
            <?php if (!$sourceStats): ?>
                <div class="text-muted">暂无数据</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>渠道来源</th><th class="nowrap">客资数</th><th class="nowrap">占比</th></tr></thead>
                        <tbody>
                        <?php foreach ($sourceStats as $s): ?>
                            <tr>
                                <td><?= e($s['grp'] ?: '未填写') ?></td>
                                <td class="mono"><?= (int) $s['total'] ?></td>
                                <td class="mono text-muted"><?= $total > 0 ? round((int) $s['total'] / $total * 100, 1) : 0 ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><span>客户意向分布</span></div>
        <div class="card-body">
            <div class="kv-list">
                <?php foreach ($intents as $key => $meta): ?>
                    <div class="kv">
                        <span class="k"><?= e($meta['label']) ?></span>
                        <span class="v"><?= (int) ($intentMap[$key] ?? 0) ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="kv">
                    <span class="k">未评估</span>
                    <span class="v"><?= (int) ($intentMap[''] ?? 0) ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><span>优先级分布</span></div>
        <div class="card-body">
            <div class="kv-list">
                <?php foreach (config('business.priorities', []) as $key => $meta): ?>
                    <div class="kv">
                        <span class="k"><?= e($meta['label']) ?></span>
                        <span class="v"><?= (int) ($priorityMap[$key] ?? 0) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="divider"></div>
            <div class="kv-list">
                <div class="kv"><span class="k">公海池（未分配）</span><span class="v"><?= (int) $poolCount ?></span></div>
                <div class="kv"><span class="k">超期未跟进</span><span class="v text-danger"><?= count($stalledList) ?></span></div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <span>员工业绩排行</span>
        <div class="spacer"></div>
        <span class="text-muted" style="font-size:12.5px">按成交数排序</span>
    </div>
    <div class="card-body tight">
        <?php if (!$performance): ?>
            <div class="empty"><div class="big">📊</div>暂无业绩数据</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th class="nowrap">员工</th>
                        <th class="nowrap">部门</th>
                        <th class="nowrap">客资总数</th>
                        <th class="nowrap">成交</th>
                        <th class="nowrap">意向</th>
                        <th class="nowrap">无效</th>
                        <th class="nowrap">待跟进</th>
                        <th class="nowrap" style="min-width:160px">成交率</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($performance as $row): ?>
                        <?php
                        $rowTotal = (int) $row['total'];
                        $rowDeal  = (int) $row['deal_count'];
                        $rate     = $rowTotal > 0 ? round($rowDeal / $rowTotal * 100, 1) : 0;
                        ?>
                        <tr>
                            <td class="nowrap"><span class="cell-main"><?= e($row['real_name']) ?></span></td>
                            <td class="nowrap text-soft"><?= e($row['department_name'] ?: '—') ?></td>
                            <td class="mono"><?= $rowTotal ?></td>
                            <td class="mono text-success"><?= $rowDeal ?></td>
                            <td class="mono"><?= (int) $row['intent_count'] ?></td>
                            <td class="mono text-muted"><?= (int) $row['invalid_count'] ?></td>
                            <td class="mono"><?= (int) $row['pending_count'] ?></td>
                            <td>
                                <div class="flex">
                                    <div class="bar" style="flex:1;height:8px;background:#f1f5f9;border-radius:99px;overflow:hidden">
                                        <i style="display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#34a853,#188038);width:<?= $rate ?>%"></i>
                                    </div>
                                    <span class="mono" style="width:46px;text-align:right"><?= e($rate) ?>%</span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><span>跟进方式统计</span></div>
        <div class="card-body">
            <div class="kv-list">
                <?php if (!$followByType): ?>
                    <div class="text-muted">暂无数据</div>
                <?php else: ?>
                    <?php foreach ($followByType as $s): ?>
                        <div class="kv">
                            <span class="k"><?= e($s['grp'] ?: '未填写') ?></span>
                            <span class="v"><?= (int) $s['total'] ?> 次</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><span>员工跟进量</span></div>
        <div class="card-body">
            <div class="kv-list">
                <?php if (!$followByUser): ?>
                    <div class="text-muted">暂无数据</div>
                <?php else: ?>
                    <?php $userMap = $users; ?>
                    <?php foreach ($followByUser as $s): ?>
                        <div class="kv">
                            <span class="k"><?= e($userMap[(int) $s['grp']] ?? '未知员工') ?></span>
                            <span class="v"><?= (int) $s['total'] ?> 次</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <span>超期未跟进预警</span>
        <div class="spacer"></div>
        <span class="tag">超过 <?= (int) $stalledDays ?> 天，可被自动回收</span>
    </div>
    <div class="card-body tight">
        <?php if (!$stalledList): ?>
            <div class="empty" style="padding:34px">暂无需预警的客资 👍</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th class="nowrap">客户</th>
                        <th class="nowrap">跟进人</th>
                        <th class="nowrap">状态</th>
                        <th class="nowrap">优先级</th>
                        <th class="nowrap">最近跟进</th>
                        <th class="nowrap">未跟进天数</th>
                        <th class="nowrap"></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($stalledList as $row): ?>
                        <tr>
                            <td class="nowrap">
                                <span class="cell-main"><?= e($row['name']) ?></span>
                                <div class="cell-sub"><?= e($row['company'] ?: '') ?></div>
                            </td>
                            <td class="nowrap"><?= e($row['owner_name'] ?? '—') ?></td>
                            <td class="nowrap"><?= badge('statuses', $row['status']) ?></td>
                            <td class="nowrap"><?= badge('priorities', $row['priority']) ?></td>
                            <td class="nowrap text-muted"><?= e($row['last_follow_at'] ? substr((string) $row['last_follow_at'], 0, 10) : '从未跟进') ?></td>
                            <td class="nowrap text-danger mono"><?= days_since($row['last_follow_at'] ?? $row['assigned_at'] ?? $row['created_at']) ?> 天</td>
                            <td class="nowrap"><a class="btn btn-sm" href="<?= e(url('/customers/' . $row['id'])) ?>">查看</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
</div>
