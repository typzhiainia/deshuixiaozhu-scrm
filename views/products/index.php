<?php
/**
 * 产品管理列表
 * @var array $items
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var array $filters
 * @var array $categories
 * @var bool $canManage
 */
?>
<div class="kit-page-head">
    <h1>产品管理</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 个产品，可在新建合同时直接引用</span>
    <div class="kit-spacer"></div>
    <?php if ($canManage): ?>
        <a class="kit-btn kit-btn-primary" href="<?= e(url('/products/create')) ?>">+ 新增产品</a>
    <?php endif; ?>
</div>

<form class="kit-card kit-mb-4" method="get" action="<?= e(url('/products')) ?>">
    <div class="kit-card-body kit-filter-bar">
        <div class="kit-f-item">
            <label>关键词</label>
            <input class="kit-form-control" type="text" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="名称 / 编码 / 分类">
        </div>
        <div class="kit-f-item">
            <label>分类</label>
            <select class="kit-form-select" name="category">
                <option value="">全部分类</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= ($filters['category'] ?? '') === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kit-f-item">
            <label>状态</label>
            <select class="kit-form-select" name="status">
                <option value="">全部</option>
                <option value="1" <?= ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>上架中</option>
                <option value="0" <?= ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>已下架</option>
            </select>
        </div>
        <div class="kit-f-actions">
            <button class="kit-btn kit-btn-primary" type="submit">查询</button>
            <a class="kit-btn" href="<?= e(url('/products')) ?>">重置</a>
        </div>
    </div>
</form>

<div class="kit-card">
    <div class="kit-card-body kit-tight">
        <?php if (!$items): ?>
            <div class="kit-empty"><div class="kit-big">📦</div>暂无产品数据</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <th>产品名称</th>
                        <th class="kit-nowrap">编码</th>
                        <th class="kit-nowrap">分类</th>
                        <th class="kit-nowrap">单价</th>
                        <th class="kit-nowrap">单位</th>
                        <th class="kit-nowrap">状态</th>
                        <th class="kit-nowrap">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td>
                                <span class="kit-cell-main"><?= e($row['name']) ?></span>
                                <?php if (!empty($row['description'])): ?>
                                    <div class="kit-cell-sub"><?= e(mb_substr((string) $row['description'], 0, 50)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="kit-mono kit-nowrap"><?= e($row['code'] ?: '—') ?></td>
                            <td class="kit-nowrap"><?= e($row['category'] ?: '—') ?></td>
                            <td class="kit-mono kit-nowrap">¥<?= e(number_format((float) $row['price'], 2)) ?></td>
                            <td class="kit-nowrap"><?= e($row['unit'] ?: '套') ?></td>
                            <td class="kit-nowrap">
                                <?php if ((int) $row['status'] === 1): ?>
                                    <span class="kit-badge kit-badge-success">上架</span>
                                <?php else: ?>
                                    <span class="kit-badge kit-badge-neutral">下架</span>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap">
                                <?php if ($canManage): ?>
                                    <a class="kit-btn kit-btn-sm" href="<?= e(url('/products/' . (int) $row['id'] . '/edit')) ?>">编辑</a>
                                    <form method="post" action="<?= e(url('/products/' . (int) $row['id'] . '/delete')) ?>" style="display:inline" data-confirm="确认删除该产品？">
                                        <?= csrf_field() ?>
                                        <button class="kit-btn kit-btn-sm kit-btn-danger" type="submit">删除</button>
                                    </form>
                                <?php else: ?>
                                    <span class="kit-text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ((int) $pages > 1): ?>
                <div class="kit-mt-3" style="padding:0 12px 12px">
                    <?= paginate_links((int) $page, (int) $pages, $filters) ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
