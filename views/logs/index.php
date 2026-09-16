<?php
/**
 * 操作日志
 */
$baseQuery = query_string($filters);
$userMap = $users;
?>
<div class="kit-page-head" data-list-head>
    <h1>操作日志</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 条记录，记录登录、客资流转、分配回收、员工与角色变更等关键操作</span>
</div>

<form class="kit-filter-bar" method="get" action="<?= e(url('/logs')) ?>" data-autosubmit>
    <div class="kit-f-item kit-grow">
        <label>关键字</label>
        <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="账号 / 操作内容" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="账号 / 操作内容">
    </div>
    <div class="kit-f-item">
        <label>模块</label>
        <select class="kit-form-select" name="module" name="module">
            <option value="">全部</option>
            <?php foreach ($modules as $module): ?>
                <option value="<?= e($module) ?>" <?= ($filters['module'] ?? '') === $module ? 'selected' : '' ?>><?= e($module) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>操作人</label>
        <select class="kit-form-select" name="user_id" name="user_id">
            <option value="">全部</option>
            <?php foreach ($userMap as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['user_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>开始日期</label>
        <input class="kit-form-control" type="date" name="date_from" value="<?= e($filters['date_from'] ?? '') ?>" type="date" name="date_from" value="<?= e($filters['date_from'] ?? '') ?>">
    </div>
    <div class="kit-f-item">
        <label>结束日期</label>
        <input class="kit-form-control" type="date" name="date_to" value="<?= e($filters['date_to'] ?? '') ?>" type="date" name="date_to" value="<?= e($filters['date_to'] ?? '') ?>">
    </div>
    <div class="kit-f-actions">
        <button class="kit-btn kit-visually-hidden" type="submit">查询</button>
        <span class="kit-live-hint">条件变更后自动刷新</span>
        <a class="kit-btn" href="<?= e(url('/logs')) ?>">清空</a>
    </div>
</form>

<div class="kit-card" data-list-results>
    <div class="kit-card-body kit-tight">
        <?php if (!$items): ?>
            <div class="kit-empty"><div class="kit-big">📜</div>暂无日志</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <th class="kit-nowrap">时间</th>
                        <th class="kit-nowrap">操作人</th>
                        <th class="kit-nowrap">模块</th>
                        <th class="kit-nowrap">操作</th>
                        <th class="kit-col-grow">详情</th>
                        <th class="kit-nowrap">IP</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td class="kit-nowrap"><?= e(substr((string) $row['created_at'], 0, 19)) ?></td>
                            <td class="kit-nowrap">
                                <?= e($row['username']) ?>
                                <?php if (!empty($row['user_id']) && isset($userMap[(int) $row['user_id']])): ?>
                                    <div class="kit-cell-sub"><?= e($userMap[(int) $row['user_id']]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap"><span class="kit-tag"><?= e($row['module']) ?></span></td>
                            <td class="kit-nowrap"><?= e($row['action']) ?></td>
                            <td class="kit-text-soft kit-col-grow"><?= e($row['detail']) ?></td>
                            <td class="kit-nowrap kit-text-muted"><?= e($row['ip']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= paginate_links((int) $page, (int) $pages, $baseQuery) ?>
        <?php endif; ?>
    </div>
</div>
