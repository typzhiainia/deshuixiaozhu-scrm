<?php
/**
 * 登录日志
 *
 * @var array $items
 * @var array $filters
 */
$baseQuery = query_string($filters);
$channelLabels = ['web' => 'Web', 'api' => 'App / API'];
?>
<div class="kit-page-head" data-list-head>
    <h1>登录日志</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 条记录，包含登录成功与登录失败</span>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/logs')) ?>">操作日志</a>
</div>

<form class="kit-filter-bar" method="get" action="<?= e(url('/logs/logins')) ?>" data-autosubmit>
    <div class="kit-f-item kit-grow">
        <label>关键字</label>
        <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>"
               placeholder="账号 / IP / 设备 / 原因">
    </div>
    <div class="kit-f-item">
        <label>结果</label>
        <select class="kit-form-select" name="success">
            <option value="">全部</option>
            <option value="0" <?= (string) ($filters['success'] ?? '') === '0' ? 'selected' : '' ?>>失败</option>
            <option value="1" <?= (string) ($filters['success'] ?? '') === '1' ? 'selected' : '' ?>>成功</option>
        </select>
    </div>
    <div class="kit-f-item">
        <label>登录方式</label>
        <select class="kit-form-select" name="channel">
            <option value="">全部</option>
            <?php foreach ($channelLabels as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= ($filters['channel'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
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
            <div class="kit-empty"><div class="kit-big">🛡️</div>暂无登录记录</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <th class="kit-nowrap">时间</th>
                        <th class="kit-nowrap">账号</th>
                        <th class="kit-nowrap">方式</th>
                        <th class="kit-nowrap">结果</th>
                        <th class="kit-nowrap">IP</th>
                        <th class="kit-col-grow">设备 / 原因</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td class="kit-nowrap"><?= e(substr((string) $row['created_at'], 0, 19)) ?></td>
                            <td class="kit-nowrap"><?= e($row['username'] ?: '—') ?></td>
                            <td class="kit-nowrap"><span class="kit-tag"><?= e($channelLabels[$row['channel']] ?? $row['channel']) ?></span></td>
                            <td class="kit-nowrap">
                                <?php if (!empty($row['success'])): ?>
                                    <span class="kit-badge kit-badge-success">成功</span>
                                <?php else: ?>
                                    <span class="kit-badge kit-badge-danger">失败</span>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap kit-text-muted"><?= e($row['ip'] ?: '—') ?></td>
                            <td class="kit-col-grow">
                                <?php if (!empty($row['reason'])): ?>
                                    <?= e($row['reason']) ?>
                                <?php elseif (!empty($row['user_agent'])): ?>
                                    <?= e(str_limit($row['user_agent'], 100)) ?>
                                <?php else: ?>
                                    <span class="kit-text-muted">—</span>
                                <?php endif; ?>
                                <?php if (!empty($row['user_agent'])): ?>
                                    <div class="kit-cell-sub"><?= e(str_limit($row['user_agent'], 120)) ?></div>
                                <?php endif; ?>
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
