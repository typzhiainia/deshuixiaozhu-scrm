<?php
/**
 * 操作日志
 */
$baseQuery = query_string($filters);
$userMap = $users;
?>
<div class="page-head" data-list-head>
    <h1>操作日志</h1>
    <span class="sub">共 <?= (int) $total ?> 条记录，记录登录、客资流转、分配回收、员工与角色变更等关键操作</span>
</div>

<form class="filter-bar" method="get" action="<?= e(url('/logs')) ?>" data-autosubmit>
    <div class="f-item grow">
        <label>关键字</label>
        <input type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="账号 / 操作内容">
    </div>
    <div class="f-item">
        <label>模块</label>
        <select name="module">
            <option value="">全部</option>
            <?php foreach ($modules as $module): ?>
                <option value="<?= e($module) ?>" <?= ($filters['module'] ?? '') === $module ? 'selected' : '' ?>><?= e($module) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>操作人</label>
        <select name="user_id">
            <option value="">全部</option>
            <?php foreach ($userMap as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['user_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>开始日期</label>
        <input type="date" name="date_from" value="<?= e($filters['date_from'] ?? '') ?>">
    </div>
    <div class="f-item">
        <label>结束日期</label>
        <input type="date" name="date_to" value="<?= e($filters['date_to'] ?? '') ?>">
    </div>
    <div class="f-actions">
        <button class="btn visually-hidden" type="submit">查询</button>
        <span class="live-hint">条件变更后自动刷新</span>
        <a class="btn" href="<?= e(url('/logs')) ?>">清空</a>
    </div>
</form>

<div class="card" data-list-results>
    <div class="card-body tight">
        <?php if (!$items): ?>
            <div class="empty"><div class="big">📜</div>暂无日志</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th class="nowrap">时间</th>
                        <th class="nowrap">操作人</th>
                        <th class="nowrap">模块</th>
                        <th class="nowrap">操作</th>
                        <th class="col-grow">详情</th>
                        <th class="nowrap">IP</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td class="nowrap"><?= e(substr((string) $row['created_at'], 0, 19)) ?></td>
                            <td class="nowrap">
                                <?= e($row['username']) ?>
                                <?php if (!empty($row['user_id']) && isset($userMap[(int) $row['user_id']])): ?>
                                    <div class="cell-sub"><?= e($userMap[(int) $row['user_id']]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="nowrap"><span class="tag"><?= e($row['module']) ?></span></td>
                            <td class="nowrap"><?= e($row['action']) ?></td>
                            <td class="text-soft col-grow"><?= e($row['detail']) ?></td>
                            <td class="nowrap text-muted"><?= e($row['ip']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= paginate_links((int) $page, (int) $pages, $baseQuery) ?>
        <?php endif; ?>
    </div>
</div>
