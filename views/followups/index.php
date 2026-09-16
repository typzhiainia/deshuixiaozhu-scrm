<?php
/**
 * 跟进记录列表
 */
$baseQuery = query_string($filters);
?>
<div class="kit-page-head" data-list-head>
    <h1>跟进记录</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 条记录 · 数据范围 <?= e(\App\Support\Acl::scopeLabel()) ?></span>
    <div class="kit-spacer"></div>
    <a class="kit-btn <?= (\App\Support\Acl::scope() !== 'all') ? '' : '' ?>" href="<?= e(url('/followups', array_merge($baseQuery, ['mine' => 1]))) ?>">只看我的</a>
    <a class="kit-btn" href="<?= e(url('/followups')) ?>">重置</a>
</div>

<form class="kit-filter-bar" method="get" action="<?= e(url('/followups')) ?>" data-autosubmit>
    <div class="kit-f-item kit-grow">
        <label>关键字</label>
        <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 公司 / 跟进内容" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 公司 / 跟进内容">
    </div>
    <div class="kit-f-item">
        <label>跟进人</label>
        <select class="kit-form-select" name="user_id" name="user_id">
            <option value="">全部</option>
            <?php foreach ($users as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['user_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>跟进方式</label>
        <select class="kit-form-select" name="follow_type" name="follow_type">
            <option value="">全部</option>
            <?php foreach ($options['followTypes'] as $type): ?>
                <option value="<?= e($type) ?>" <?= ($filters['follow_type'] ?? '') === $type ? 'selected' : '' ?>><?= e($type) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>跟进后状态</label>
        <select class="kit-form-select" name="status_after" name="status_after">
            <option value="">全部</option>
            <?php foreach ($options['statuses'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['status_after'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>客户意向</label>
        <select class="kit-form-select" name="intent" name="intent">
            <option value="">全部</option>
            <?php foreach ($options['intents'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['intent'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>渠道来源</label>
        <select class="kit-form-select" name="source" name="source">
            <option value="">全部</option>
            <?php foreach ($options['channels'] as $channel): ?>
                <option value="<?= e($channel) ?>" <?= ($filters['source'] ?? '') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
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
        <button type="submit" class="kit-btn kit-visually-hidden">查询</button>
        <span class="kit-live-hint">条件变更后自动刷新</span>
    </div>
</form>

<div class="kit-grid kit-grid-side" data-list-results>
    <div class="kit-card">
        <div class="kit-card-body kit-tight">
            <?php if (!$items): ?>
                <div class="kit-empty"><div class="kit-big">📝</div>暂无跟进记录</div>
            <?php else: ?>
                <div class="kit-table-wrap">
                    <table class="kit-table">
                        <thead>
                        <tr>
                            <th class="kit-nowrap">跟进时间</th>
                            <th class="kit-nowrap">客户</th>
                            <th class="kit-nowrap">跟进人</th>
                            <th class="kit-nowrap">方式</th>
                            <th class="kit-nowrap">状态</th>
                            <th class="kit-nowrap">意向</th>
                            <th class="kit-nowrap">渠道</th>
                            <th class="kit-col-grow">跟进备注</th>
                            <th class="kit-nowrap"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $row): ?>
                            <tr>
                                <td class="kit-nowrap">
                                    <?= e(substr((string) $row['follow_at'], 0, 16)) ?>
                                    <div class="kit-cell-sub"><?= e(human_time($row['follow_at'])) ?></div>
                                </td>
                                <td class="kit-nowrap">
                                    <a href="<?= e(url('/customers/' . $row['customer_id'])) ?>"><?= e($row['customer_name']) ?></a>
                                    <div class="kit-cell-sub"><?= e($row['customer_company'] ?: '') ?></div>
                                </td>
                                <td class="kit-nowrap">
                                    <?= e($row['user_name'] ?? '—') ?>
                                    <div class="kit-cell-sub"><?= e($row['department_name'] ?: '') ?></div>
                                </td>
                                <td class="kit-nowrap"><span class="kit-tag"><?= e($row['follow_type'] ?: '跟进') ?></span></td>
                                <td class="kit-nowrap"><?= badge('statuses', $row['status_after']) ?></td>
                                <td class="kit-nowrap"><?= badge('intents', $row['intent']) ?></td>
                                <td class="kit-nowrap kit-text-soft"><?= e($row['source'] ?: '—') ?></td>
                                <td class="kit-col-grow" style="min-width:260px"><?= e(str_limit($row['content'], 120)) ?></td>
                                <td class="kit-nowrap">
                                    <?php if (\App\Support\Acl::can('followup.delete')): ?>
                                        <form method="post" action="<?= e(url('/followups/' . $row['id'] . '/delete')) ?>" style="margin:0"
                                              data-ajax="list"
                                              data-confirm="确认删除该跟进记录？" data-confirm-title="删除跟进记录"
                                              data-confirm-ok="删除" data-confirm-danger>
                                            <?= csrf_field() ?>
                                            <button class="kit-btn kit-btn-sm kit-btn-danger" type="submit">删除</button>
                                        </form>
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

    <div>
        <div class="kit-card">
            <div class="kit-card-head"><span>跟进方式分布</span></div>
            <div class="kit-card-body">
                <div class="kit-kv-list">
                    <?php if (!$typeStats): ?>
                        <div class="kit-text-muted">暂无数据</div>
                    <?php else: ?>
                        <?php foreach ($typeStats as $s): ?>
                            <div class="kit-kv"><span class="kit-k"><?= e($s['grp'] ?: '未填写') ?></span><span class="kit-v"><?= (int) $s['total'] ?></span></div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="kit-card">
            <div class="kit-card-head"><span>跟进量排行</span></div>
            <div class="kit-card-body">
                <div class="kit-kv-list">
                    <?php if (!$userStats): ?>
                        <div class="kit-text-muted">暂无数据</div>
                    <?php else: ?>
                        <?php foreach ($userStats as $s): ?>
                            <div class="kit-kv">
                                <span class="kit-k"><?= e($userMap[(int) $s['grp']] ?? ('已删除员工 #' . (int) $s['grp'])) ?></span>
                                <span class="kit-v"><?= (int) $s['total'] ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="kit-card">
            <div class="kit-card-head"><span>跟进结果分布</span></div>
            <div class="kit-card-body">
                <div class="kit-kv-list">
                    <?php $statusMap = []; ?>
                    <?php foreach (($statusStats ?? []) as $s) { $statusMap[(string) $s['grp']] = (int) $s['total']; } ?>
                    <?php foreach ($options['statuses'] as $key => $meta): ?>
                        <div class="kit-kv">
                            <span class="kit-k"><?= e($meta['label']) ?></span>
                            <span class="kit-v"><?= (int) ($statusMap[$key] ?? 0) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
