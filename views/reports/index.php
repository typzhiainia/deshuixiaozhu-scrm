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
    <?php if ($provinceStats): ?>
        <div class="f-item">
            <label>归属地省份</label>
            <select name="province" data-area-province>
                <option value="">全部</option>
                <?php foreach (array_keys($provinceStats) as $province): ?>
                    <option value="<?= e($province) ?>" <?= ($filters['province'] ?? '') === (string) $province ? 'selected' : '' ?>><?= e($province) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="f-item">
            <label>归属地城市</label>
            <select name="city" data-area-city data-area-from="province" title="请先选择省份">
                <option value="">全部</option>
                <?php foreach ($cityStats as $province => $cities): ?>
                    <optgroup label="<?= e($province) ?>" data-area-group="<?= e($province) ?>">
                        <?php foreach (array_keys($cities) as $city): ?>
                            <option value="<?= e($city) ?>" data-area-group="<?= e($province) ?>" <?= ($filters['city'] ?? '') === (string) $city ? 'selected' : '' ?>><?= e($city) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="f-actions">
        <?php /* 隐藏提交按钮：条件变化即自动刷新，这里只为保留回车提交与无脚本兜底 */ ?>
        <button class="visually-hidden" type="submit">生成报表</button>
        <span class="live-hint">条件变更后自动刷新</span>
        <a class="btn" href="<?= e(url('/reports')) ?>">重置</a>
    </div>
</form>

<div data-list-results>
<div class="grid grid-5" style="margin-bottom:18px">
    <div class="stat blue"><div class="accent"></div><div class="label">区间新增客资</div><div class="value"><?= (int) $total ?></div><div class="hint">已分配 <?= (int) $assignedCount ?> 条</div></div>
    <div class="stat green"><div class="accent"></div><div class="label">已成交</div><div class="value"><?= (int) $dealCount ?></div><div class="hint">转化率 <?= e($conversion) ?>%</div></div>
    <div class="stat violet"><div class="accent"></div><div class="label">意向客户</div><div class="value"><?= (int) ($statusSummary['intent'] ?? 0) ?></div><div class="hint">距成交一步之遥</div></div>
    <div class="stat red"><div class="accent"></div><div class="label">无效 / 流失</div><div class="value"><?= (int) $invalidCount ?></div><div class="hint">占比 <?= e($invalidRate) ?>%</div></div>
    <div class="stat slate"><div class="accent"></div><div class="label">跟进记录</div><div class="value"><?= (int) $followTotal ?></div><div class="hint">区间内跟进总量</div></div>
</div>

<div class="card card--chart">
    <div class="card-head">
        <span>新增 / 成交趋势</span>
        <div class="spacer"></div>
        <span class="tag"><span style="display:inline-block;width:8px;height:8px;background:#93c5fd;border-radius:2px"></span> 新增</span>
        <span class="tag"><span style="display:inline-block;width:8px;height:8px;background:#2563eb;border-radius:2px"></span> 成交</span>
    </div>
    <div class="card-body">
        <?php if ($trendNote !== ''): ?>
            <div class="text-muted" style="margin-bottom:10px"><?= e($trendNote) ?></div>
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
            <div class="bar-chart" data-chart="overview">
                <?php foreach ($trend as $t): ?>
                    <?php
                    $h1 = round((int) $t['created'] / $maxTrend * 100);
                    $h2 = round((int) $t['deal'] / $maxTrend * 100);
                    ?>
                    <div class="col chart-hit" tabindex="0">
                        <div class="stack">
                            <div class="b2" style="height:<?= $h2 ?>%"></div>
                            <div class="b1" style="height:<?= $h1 ?>%"></div>
                        </div>
                        <span class="chart-tip" role="tooltip">
                            <span class="tip-head"><?= e($t['date']) ?></span>
                            <span class="tip-row"><i>新增客资</i><b><?= (int) $t['created'] ?> 条</b></span>
                            <span class="tip-row"><i>成交数量</i><b><?= (int) $t['deal'] ?> 单</b></span>
                        </span>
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

<?php
// 成交趋势：柱状为每日成交，虚线为 7 日移动平均（趋势值）
$maxDeal   = 1;
$dealCount = count($dealTrend);
foreach ($dealTrend as $row) {
    $maxDeal = max($maxDeal, (int) $row['deal']);
}
$maPoints = [];
foreach ($dealTrend as $i => $row) {
    // 折线用 0~100 百分比坐标：x 取列中心，y 由 7 日均值归一化。
    // 配合 vector-effect="non-scaling-stroke"，容器变宽时线宽不会被拉变形。
    $x = $dealCount > 0 ? round(($i + 0.5) / $dealCount * 100, 3) : 0.0;
    $y = round(100 - ((float) $row['avg7'] / $maxDeal * 100), 3);
    $maPoints[] = $x . ',' . $y;
}
$hasDeal = false;
foreach ($dealTrend as $row) {
    if ((int) $row['deal'] > 0) { $hasDeal = true; break; }
}
$directions = ['up' => ['上行', 'green'], 'down' => ['下行', 'red'], 'flat' => ['震荡', 'slate']];
[$dirLabel, $dirTone] = $directions[$dealSummary['direction']] ?? ['震荡', 'slate'];
// 摘要统计的是「图表窗口内」的数字：区间被裁剪时要如实标注，否则"区间成交"会让人以为是全区间
$dealScopeLabel = $trendNote !== '' ? '近 ' . (int) $dealSummary['days'] . ' 天' : '区间';
?>
<div class="card card--chart">
    <div class="card-head">
        <span>成交趋势</span>
        <div class="spacer"></div>
        <span class="badge badge-<?= e($dirTone) ?>">趋势<?= e($dirLabel) ?></span>
    </div>
    <div class="card-body">
        <?php if ($trendNote !== ''): ?>
            <div class="text-muted" style="margin-bottom:10px"><?= e($trendNote) ?></div>
        <?php endif; ?>
        <?php if (!$dealTrend || !$hasDeal): ?>
            <div class="empty" style="padding:34px">
                <div class="big">📊</div>统计区间内暂无成交记录，可调整日期范围查看
            </div>
        <?php else: ?>
            <div class="chart-summary">
                <div class="chart-stat"><span class="k"><?= e($dealScopeLabel) ?>成交</span><span class="v"><?= (int) $dealSummary['total'] ?> 单</span></div>
                <div class="chart-stat"><span class="k"><?= e($dealScopeLabel) ?>日均</span><span class="v"><?= e($dealSummary['average']) ?> 单</span></div>
                <div class="chart-stat">
                    <span class="k">单日峰值</span>
                    <span class="v"><?= (int) $dealSummary['peak'] ?> 单<span class="sub"><?= e($dealSummary['peak_date']) ?></span></span>
                </div>
                <div class="chart-stat">
                    <span class="k">环比上升 / 下降</span>
                    <span class="v"><?= (int) $dealSummary['up_days'] ?> / <?= (int) $dealSummary['down_days'] ?> 天</span>
                </div>
            </div>

            <div class="trend-plot" data-chart="deal">
                <?php if (count($maPoints) > 1): ?>
                    <svg class="trend-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                        <polyline points="<?= e(implode(' ', $maPoints)) ?>" vector-effect="non-scaling-stroke"></polyline>
                    </svg>
                <?php endif; ?>
                <?php foreach ($dealTrend as $row): ?>
                    <?php $barHeight = round((int) $row['deal'] / $maxDeal * 100); ?>
                    <div class="trend-col chart-hit" tabindex="0">
                        <span class="trend-bar<?= (int) $row['deal'] === 0 ? ' is-zero' : '' ?>" style="height:<?= $barHeight ?>%"></span>
                        <span class="chart-tip" role="tooltip">
                            <span class="tip-head"><?= e($row['date']) ?><em><?= e($row['weekday']) ?></em></span>
                            <span class="tip-row"><i>成交数量</i><b><?= (int) $row['deal'] ?> 单</b></span>
                            <span class="tip-row"><i>当日新增</i><b><?= (int) $row['created'] ?> 条</b></span>
                            <span class="tip-row"><i>成交占比</i><b><?= $row['ratio'] === null ? '—' : e($row['ratio']) . '%' ?></b></span>
                            <span class="tip-row">
                                <i>较前一日</i>
                                <?php if ($row['delta'] === null): ?>
                                    <b class="flat">—</b>
                                <?php elseif ((int) $row['delta'] > 0): ?>
                                    <b class="up">+<?= (int) $row['delta'] ?> ↑</b>
                                <?php elseif ((int) $row['delta'] < 0): ?>
                                    <b class="down"><?= (int) $row['delta'] ?> ↓</b>
                                <?php else: ?>
                                    <b class="flat">持平</b>
                                <?php endif; ?>
                            </span>
                            <span class="tip-row"><i>7 日均值</i><b><?= e($row['avg7']) ?> 单</b></span>
                            <span class="tip-row"><i>累计成交</i><b><?= (int) $row['cumulative'] ?> 单</b></span>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="trend-axis">
                <span><?= e($dealTrend[0]['date']) ?></span>
                <span class="trend-legend"><i></i>7 日移动平均</span>
                <span><?= e($dealTrend[$dealCount - 1]['date']) ?></span>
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

<?php
// 城市分布：选中省份时看该省明细，否则看全国 TOP 20
$cityRows = [];
if (!empty($filters['province']) && !empty($cityStats[$filters['province']])) {
    foreach ($cityStats[$filters['province']] as $city => $count) {
        $cityRows[] = ['province' => (string) $filters['province'], 'city' => (string) $city, 'total' => (int) $count];
    }
    usort($cityRows, static fn($a, $b) => $b['total'] <=> $a['total']);
} else {
    foreach ($cityStats as $province => $cities) {
        foreach ($cities as $city => $count) {
            $cityRows[] = ['province' => (string) $province, 'city' => (string) $city, 'total' => (int) $count];
        }
    }
    usort($cityRows, static fn($a, $b) => $b['total'] <=> $a['total']);
    $cityRows = array_slice($cityRows, 0, 20);
}
$areaBase = array_diff_key($baseQuery, ['province' => 1, 'city' => 1]);
?>
<?php /* 无归属地数据时整块不展示，避免空卡片白占版面 */ ?>
<?php if ($provinceStats): ?>
<div class="card">
    <div class="card-head">
        <span>客户号码归属地分布</span>
        <div class="spacer"></div>
        <span class="text-muted" style="font-size:12.5px">按客户手机号号段自动识别，已识别 <?= (int) $areaIdentified ?> 条</span>
    </div>
    <div class="card-body">
            <div class="grid grid-2">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th class="nowrap">省份</th>
                            <th class="nowrap">客资数</th>
                            <th class="nowrap">占比</th>
                            <th class="nowrap"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($provinceStats as $province => $count): ?>
                            <tr class="<?= ($filters['province'] ?? '') === (string) $province ? 'row-active' : '' ?>">
                                <td class="nowrap"><?= e($province) ?></td>
                                <td class="mono"><?= (int) $count ?></td>
                                <td class="mono text-muted"><?= $areaIdentified > 0 ? round($count / $areaIdentified * 100, 1) : 0 ?>%</td>
                                <td class="nowrap">
                                    <a class="btn btn-sm" href="<?= e(url('/customers', array_merge($areaBase, ['province' => $province]))) ?>">查看</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th class="nowrap">城市</th>
                            <th class="nowrap">所属省份</th>
                            <th class="nowrap">客资数</th>
                            <th class="nowrap"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($cityRows as $row): ?>
                            <tr>
                                <td class="nowrap"><?= e($row['city']) ?></td>
                                <td class="nowrap text-soft"><?= e($row['province']) ?></td>
                                <td class="mono"><?= (int) $row['total'] ?></td>
                                <td class="nowrap">
                                    <a class="btn btn-sm" href="<?= e(url('/customers', array_merge($areaBase, ['province' => $row['province'], 'city' => $row['city']]))) ?>">查看</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <span>部门业绩汇总</span>
        <div class="spacer"></div>
        <span class="text-muted" style="font-size:12.5px">按客资归属部门聚合，与下方员工明细逐级对应</span>
    </div>
    <div class="card-body tight">
        <?php if (!$departmentStats): ?>
            <div class="empty"><div class="big">🏢</div>统计区间内暂无部门业绩数据</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th class="nowrap">部门</th>
                        <th class="nowrap">负责人数</th>
                        <th class="nowrap">客资总数</th>
                        <th class="nowrap">成交</th>
                        <th class="nowrap">意向</th>
                        <th class="nowrap">无效</th>
                        <th class="nowrap">待跟进</th>
                        <th class="nowrap">成交率</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php
                    $deptTotal = 0;
                    $deptDeal  = 0;
                    foreach ($departmentStats as $row) {
                        $deptTotal += (int) $row['total'];
                        $deptDeal  += (int) $row['deal_count'];
                    }
                    ?>
                    <?php foreach ($departmentStats as $row): ?>
                        <?php
                        $dTotal = (int) $row['total'];
                        $dDeal  = (int) $row['deal_count'];
                        $dRate  = $dTotal > 0 ? round($dDeal / $dTotal * 100, 1) : 0;
                        ?>
                        <tr>
                            <td class="nowrap"><span class="cell-main"><?= e($row['department_name'] ?: '未归属部门') ?></span></td>
                            <td class="mono"><?= (int) $row['owner_count'] ?></td>
                            <td class="mono"><?= $dTotal ?></td>
                            <td class="mono text-success"><?= $dDeal ?></td>
                            <td class="mono"><?= (int) $row['intent_count'] ?></td>
                            <td class="mono text-muted"><?= (int) $row['invalid_count'] ?></td>
                            <td class="mono"><?= (int) $row['pending_count'] ?></td>
                            <td class="mono"><?= e($dRate) ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                    <tr>
                        <th class="nowrap">合计</th>
                        <th></th>
                        <th class="mono"><?= (int) $deptTotal ?></th>
                        <th class="mono"><?= (int) $deptDeal ?></th>
                        <th colspan="3"></th>
                        <th class="mono"><?= $deptTotal > 0 ? round($deptDeal / $deptTotal * 100, 1) : 0 ?>%</th>
                    </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <span>员工业绩排行</span>
        <div class="spacer"></div>
        <span class="text-muted" style="font-size:12.5px">按成交数排序，部门取员工当前所属部门</span>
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
        <div class="card-head">
            <span>员工跟进量</span>
            <div class="spacer"></div>
            <span class="text-muted" style="font-size:12px">按跟进记录的实际操作人统计</span>
        </div>
        <div class="card-body">
            <div class="kv-list">
                <?php if (!$followByUser): ?>
                    <div class="text-muted">暂无数据</div>
                <?php else: ?>
                    <?php foreach ($followByUser as $s): ?>
                        <div class="kv">
                            <?php /* 姓名映射用全量员工表，不能复用带数据范围的 $users，否则范围外的人会显示成「未知员工」 */ ?>
                            <span class="k"><?= e($userMap[(int) $s['grp']] ?? ('已删除员工 #' . (int) $s['grp'])) ?></span>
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
