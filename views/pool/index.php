<?php
/**
 * 公海池
 */
$canClaim = \App\Support\Acl::can('customer.claim');
$baseQuery = query_string($filters);
?>
<div class="kit-page-head" data-list-head>
    <h1>公海池</h1>
    <span class="kit-sub">未被分配的客资集中在此，有领取权限的员工可自行领取</span>
    <div class="kit-spacer"></div>
    <span class="kit-tag">共 <?= (int) $total ?> 条</span>
</div>

<div class="kit-grid kit-grid-4" style="margin-bottom:16px" data-list-chips>
    <div class="kit-stat kit-primary">
        <div class="kit-label">公海客资</div>
        <div class="kit-value"><?= (int) $total ?></div>
        <div class="kit-hint">可领取资源总量</div>
    </div>
    <div class="kit-stat kit-warning">
        <div class="kit-label">今日已领取</div>
        <div class="kit-value"><?= (int) $claimedToday ?> / <?= (int) $claimLimit ?></div>
        <div class="kit-hint">超出上限将无法继续领取</div>
    </div>
    <div class="kit-stat kit-violet">
        <div class="kit-label">超期回收阈值</div>
        <div class="kit-value"><?= (int) $stalledDays ?> 天</div>
        <div class="kit-hint">分配给员工后超期未跟进自动回收</div>
    </div>
    <div class="kit-stat kit-neutral">
        <div class="kit-label">渠道来源</div>
        <div class="kit-value"><?= count($sourceStats) ?></div>
        <div class="kit-hint">公海客资覆盖渠道数</div>
    </div>
</div>

<?php if ($canClaim): ?>
    <div class="kit-card">
        <div class="kit-card-head">批量领取</div>
        <div class="kit-card-body">
            <form method="post" action="<?= e(url('/pool/claim-batch')) ?>" class="kit-d-flex kit-align-center kit-gap-2 kit-flex-wrap" style="gap:10px;align-items:flex-end" data-ajax="list">
                <?= csrf_field() ?>
                <div class="kit-form-group" style="min-width:160px">
                    <label>领取优先级</label>
                    <select class="kit-form-select" name="priority" name="priority">
                        <option value="">不限</option>
                        <?php foreach ($options['priorities'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>"><?= e($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="kit-form-group" style="min-width:120px">
                    <label>领取数量</label>
                    <input class="kit-form-control" type="number" name="count" value="5" min="1" max="20" type="number" name="count" value="5" min="1" max="20">
                </div>
                <button class="kit-btn kit-btn-primary" type="submit">一键领取</button>
                <div class="kit-text-muted" style="font-size:12.5px;padding-bottom:8px">
                    按「当前筛选条件的优先级」批量领取，今日剩余可领取
                    <strong><?= max(0, (int) $claimLimit - (int) $claimedToday) ?></strong> 条
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<form class="kit-filter-bar" method="get" action="<?= e(url('/pool')) ?>" data-autosubmit>
    <div class="kit-f-item kit-grow">
        <label>关键字</label>
        <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 电话 / 公司" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 电话 / 公司">
    </div>
    <div class="kit-f-item">
        <label>优先级</label>
        <select class="kit-form-select" name="priority" name="priority">
            <option value="">全部</option>
            <?php foreach ($options['priorities'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['priority'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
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
        <label>客户意向</label>
        <select class="kit-form-select" name="intent" name="intent">
            <option value="">全部</option>
            <?php foreach ($options['intents'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['intent'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>释放日期起</label>
        <input class="kit-form-control" type="date" name="created_from" value="<?= e($filters['created_from'] ?? '') ?>" type="date" name="created_from" value="<?= e($filters['created_from'] ?? '') ?>">
    </div>
    <div class="kit-f-item">
        <label>释放日期止</label>
        <input class="kit-form-control" type="date" name="created_to" value="<?= e($filters['created_to'] ?? '') ?>" type="date" name="created_to" value="<?= e($filters['created_to'] ?? '') ?>">
    </div>
    <div class="kit-f-actions">
        <button type="submit" class="kit-btn kit-visually-hidden">查询</button>
        <span class="kit-live-hint">条件变更后自动刷新</span>
        <a class="kit-btn" href="<?= e(url('/pool')) ?>">清空</a>
    </div>
</form>

<div class="kit-card" data-list-results>
    <div class="kit-card-body kit-tight">
        <?php if (!$items): ?>
            <div class="kit-empty"><div class="kit-big">🌊</div>公海池暂无客资</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <th class="kit-nowrap">客户</th>
                        <th class="kit-nowrap">联系方式</th>
                        <th class="kit-nowrap">渠道来源</th>
                        <th class="kit-nowrap">优先级</th>
                        <th class="kit-nowrap">意向</th>
                        <th class="kit-nowrap">行业 / 区域</th>
                        <th class="kit-nowrap">入池时间</th>
                        <th class="kit-nowrap">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td>
                                <div class="kit-cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                <div class="kit-cell-sub"><?= e($row['company'] ?: '—') ?> · #<?= (int) $row['id'] ?></div>
                            </td>
                            <td class="kit-nowrap"><?= e($row['phone'] ?: '—') ?></td>
                            <td class="kit-nowrap"><span class="kit-tag"><?= e($row['source'] ?: '未填写') ?></span></td>
                            <td class="kit-nowrap"><?= badge('priorities', $row['priority']) ?></td>
                            <td class="kit-nowrap"><?= badge('intents', $row['intent']) ?></td>
                            <td class="kit-nowrap kit-text-soft"><?= e(($row['industry'] ?: '—') . ' / ' . ($row['region'] ?: '—')) ?></td>
                            <td class="kit-nowrap kit-text-muted"><?= e(substr((string) $row['created_at'], 0, 10)) ?></td>
                            <td class="kit-nowrap">
                                <div class="kit-actions">
                                    <a class="kit-btn kit-btn-sm" href="<?= e(url('/customers/' . $row['id'])) ?>">详情</a>
                                    <?php if ($canClaim): ?>
                                        <form method="post" action="<?= e(url('/customers/' . $row['id'] . '/claim')) ?>"
                                              style="margin:0" data-ajax="list">
                                            <?= csrf_field() ?>
                                            <button class="kit-btn kit-btn-sm kit-btn-primary" type="submit">领取</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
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
