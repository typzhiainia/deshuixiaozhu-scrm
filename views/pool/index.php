<?php
/**
 * 公海池
 */
$canClaim = \App\Support\Acl::can('customer.claim');
$baseQuery = query_string($filters);
?>
<div class="page-head" data-list-head>
    <h1>公海池</h1>
    <span class="sub">未被分配的客资集中在此，有领取权限的员工可自行领取</span>
    <div class="spacer"></div>
    <span class="tag">共 <?= (int) $total ?> 条</span>
</div>

<div class="grid grid-4" style="margin-bottom:16px" data-list-chips>
    <div class="stat blue">
        <div class="accent"></div>
        <div class="label">公海客资</div>
        <div class="value"><?= (int) $total ?></div>
        <div class="hint">可领取资源总量</div>
    </div>
    <div class="stat amber">
        <div class="accent"></div>
        <div class="label">今日已领取</div>
        <div class="value"><?= (int) $claimedToday ?> / <?= (int) $claimLimit ?></div>
        <div class="hint">超出上限将无法继续领取</div>
    </div>
    <div class="stat violet">
        <div class="accent"></div>
        <div class="label">超期回收阈值</div>
        <div class="value"><?= (int) $stalledDays ?> 天</div>
        <div class="hint">分配给员工后超期未跟进自动回收</div>
    </div>
    <div class="stat slate">
        <div class="accent"></div>
        <div class="label">渠道来源</div>
        <div class="value"><?= count($sourceStats) ?></div>
        <div class="hint">公海客资覆盖渠道数</div>
    </div>
</div>

<?php if ($canClaim): ?>
    <div class="card">
        <div class="card-head">批量领取</div>
        <div class="card-body">
            <form method="post" action="<?= e(url('/pool/claim-batch')) ?>" class="flex flex-wrap" style="gap:10px;align-items:flex-end" data-ajax="list">
                <?= csrf_field() ?>
                <div class="field" style="min-width:160px">
                    <label>领取优先级</label>
                    <select name="priority">
                        <option value="">不限</option>
                        <?php foreach ($options['priorities'] as $key => $meta): ?>
                            <option value="<?= e($key) ?>"><?= e($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" style="min-width:120px">
                    <label>领取数量</label>
                    <input type="number" name="count" value="5" min="1" max="20">
                </div>
                <button class="btn btn-primary" type="submit">一键领取</button>
                <div class="text-muted" style="font-size:12.5px;padding-bottom:8px">
                    按「当前筛选条件的优先级」批量领取，今日剩余可领取
                    <strong><?= max(0, (int) $claimLimit - (int) $claimedToday) ?></strong> 条
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<form class="filter-bar" method="get" action="<?= e(url('/pool')) ?>" data-autosubmit>
    <div class="f-item grow">
        <label>关键字</label>
        <input type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 电话 / 公司">
    </div>
    <div class="f-item">
        <label>优先级</label>
        <select name="priority">
            <option value="">全部</option>
            <?php foreach ($options['priorities'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['priority'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>渠道来源</label>
        <select name="source">
            <option value="">全部</option>
            <?php foreach ($options['channels'] as $channel): ?>
                <option value="<?= e($channel) ?>" <?= ($filters['source'] ?? '') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>客户意向</label>
        <select name="intent">
            <option value="">全部</option>
            <?php foreach ($options['intents'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['intent'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>释放日期起</label>
        <input type="date" name="created_from" value="<?= e($filters['created_from'] ?? '') ?>">
    </div>
    <div class="f-item">
        <label>释放日期止</label>
        <input type="date" name="created_to" value="<?= e($filters['created_to'] ?? '') ?>">
    </div>
    <div class="f-actions">
        <button type="submit" class="btn visually-hidden">查询</button>
        <span class="live-hint">条件变更后自动刷新</span>
        <a class="btn" href="<?= e(url('/pool')) ?>">清空</a>
    </div>
</form>

<div class="card" data-list-results>
    <div class="card-body tight">
        <?php if (!$items): ?>
            <div class="empty"><div class="big">🌊</div>公海池暂无客资</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th class="nowrap">客户</th>
                        <th class="nowrap">联系方式</th>
                        <th class="nowrap">渠道来源</th>
                        <th class="nowrap">优先级</th>
                        <th class="nowrap">意向</th>
                        <th class="nowrap">行业 / 区域</th>
                        <th class="nowrap">入池时间</th>
                        <th class="nowrap">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td>
                                <div class="cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                <div class="cell-sub"><?= e($row['company'] ?: '—') ?> · #<?= (int) $row['id'] ?></div>
                            </td>
                            <td class="nowrap"><?= e($row['phone'] ?: '—') ?></td>
                            <td class="nowrap"><span class="tag"><?= e($row['source'] ?: '未填写') ?></span></td>
                            <td class="nowrap"><?= badge('priorities', $row['priority']) ?></td>
                            <td class="nowrap"><?= badge('intents', $row['intent']) ?></td>
                            <td class="nowrap text-soft"><?= e(($row['industry'] ?: '—') . ' / ' . ($row['region'] ?: '—')) ?></td>
                            <td class="nowrap text-muted"><?= e(substr((string) $row['created_at'], 0, 10)) ?></td>
                            <td class="nowrap">
                                <div class="actions">
                                    <a class="btn btn-sm" href="<?= e(url('/customers/' . $row['id'])) ?>">详情</a>
                                    <?php if ($canClaim): ?>
                                        <form method="post" action="<?= e(url('/customers/' . $row['id'] . '/claim')) ?>"
                                              style="margin:0" data-ajax="list">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-primary" type="submit">领取</button>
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
