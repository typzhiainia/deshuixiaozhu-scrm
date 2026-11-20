<?php
/**
 * 通话录音列表
 *
 * @var array $items
 * @var array $filters
 * @var array $users
 * @var array $statusCounts
 */
$baseQuery = query_string($filters);
$statusLabels = \App\Models\CallRecording::STATUS_LABELS;
$directionLabels = ['inbound' => '呼入', 'outbound' => '呼出'];
?>
<div class="kit-page-head" data-list-head>
    <h1>通话录音</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 条录音 · 数据范围 <?= e(\App\Support\Acl::scopeLabel()) ?></span>
    <div class="kit-spacer"></div>
    <?php foreach ($statusCounts as $status => $count): ?>
        <?php if ($count > 0): ?>
            <span class="kit-tag"><?= e($statusLabels[$status] ?? $status) ?> <?= (int) $count ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<form class="kit-filter-bar" method="get" action="<?= e(url('/recordings')) ?>" data-autosubmit>
    <div class="kit-f-item kit-grow">
        <label>关键字</label>
        <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>"
               placeholder="客户姓名 / 公司 / 号码 / 转写 / 分析内容">
    </div>
    <div class="kit-f-item">
        <label>状态</label>
        <select class="kit-form-select" name="status">
            <option value="">全部</option>
            <?php foreach ($statusLabels as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>通话方向</label>
        <select class="kit-form-select" name="direction">
            <option value="">全部</option>
            <?php foreach ($directionLabels as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= ($filters['direction'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>上传人</label>
        <select class="kit-form-select" name="user_id">
            <option value="">全部</option>
            <?php foreach ($users as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['user_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>开始日期</label>
        <input class="kit-form-control" type="date" name="date_from" value="<?= e($filters['date_from'] ?? '') ?>">
    </div>
    <div class="kit-f-item">
        <label>结束日期</label>
        <input class="kit-form-control" type="date" name="date_to" value="<?= e($filters['date_to'] ?? '') ?>">
    </div>
    <div class="kit-f-actions">
        <button type="submit" class="kit-btn kit-visually-hidden">查询</button>
        <span class="kit-live-hint">条件变更后自动刷新</span>
    </div>
</form>

<div class="kit-card" data-list-results>
    <div class="kit-card-body kit-tight">
        <?php if (!$items): ?>
            <div class="kit-empty"><div class="kit-big">🎧</div>暂无通话录音</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <th class="kit-nowrap">通话时间</th>
                        <th class="kit-nowrap">客户</th>
                        <th class="kit-nowrap">号码</th>
                        <th class="kit-nowrap">方向</th>
                        <th class="kit-nowrap">时长</th>
                        <th class="kit-nowrap">分析状态</th>
                        <th class="kit-col-grow">摘要</th>
                        <th class="kit-nowrap">上传人</th>
                        <th class="kit-nowrap"></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <?php
                        $analysis = null;
                        if (!empty($row['analysis'])) {
                            $decoded = json_decode((string) $row['analysis'], true);
                            $analysis = is_array($decoded) ? $decoded : null;
                        }
                        $duration = (int) $row['duration'];
                        ?>
                        <tr>
                            <td class="kit-nowrap">
                                <?= e(substr((string) $row['call_time'], 0, 16)) ?>
                                <div class="kit-cell-sub"><?= e(human_time($row['call_time'])) ?></div>
                            </td>
                            <td class="kit-nowrap">
                                <?php if (!empty($row['customer_id'])): ?>
                                    <a href="<?= e(url('/customers/' . $row['customer_id'])) ?>"><?= e($row['customer_name']) ?></a>
                                    <div class="kit-cell-sub"><?= e($row['customer_company'] ?: '') ?></div>
                                <?php else: ?>
                                    <span class="kit-text-muted">未关联客资</span>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap"><?= e($row['phone'] ?: '—') ?></td>
                            <td class="kit-nowrap"><span class="kit-tag"><?= e($directionLabels[$row['direction']] ?? $row['direction']) ?></span></td>
                            <td class="kit-nowrap">
                                <?= sprintf('%02d:%02d', intdiv($duration, 60), $duration % 60) ?>
                            </td>
                            <td class="kit-nowrap"><?= \App\Models\CallRecording::statusBadge($row['status']) ?></td>
                            <td class="kit-col-grow" style="min-width:260px">
                                <?= e(str_limit($analysis['summary'] ?? ($row['transcript'] ?: '—'), 120)) ?>
                            </td>
                            <td class="kit-nowrap"><?= e($row['user_name'] ?? '—') ?></td>
                            <td class="kit-nowrap">
                                <a class="kit-btn kit-btn-sm" href="<?= e(url('/recordings/' . $row['id'])) ?>">详情</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= paginate_links((int) $page, (int) $pages, $baseQuery) ?>
        <?php endif; ?>
    </div>
</div>
