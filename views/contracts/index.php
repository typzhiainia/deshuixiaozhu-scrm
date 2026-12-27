<?php
/**
 * 合同管理列表
 * @var array $items
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var array $filters
 * @var array $summary
 * @var bool $canManage
 */
use App\Models\Contract;
?>
<div class="kit-page-head">
    <h1>合同管理</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 份合同</span>
    <div class="kit-spacer"></div>
    <?php if ($canManage): ?>
        <a class="kit-btn kit-btn-primary" href="<?= e(url('/contracts/create')) ?>">+ 新建合同</a>
    <?php endif; ?>
</div>

<div class="kit-kpi-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:16px">
    <div class="kit-card" style="padding:14px">
        <div class="kit-text-muted kit-fs-sub">合同总金额</div>
        <div style="font-size:1.35rem;font-weight:700">¥<?= e(number_format((float) $summary['total_amount'], 2)) ?></div>
    </div>
    <div class="kit-card" style="padding:14px">
        <div class="kit-text-muted kit-fs-sub">已回款金额</div>
        <div style="font-size:1.35rem;font-weight:700;color:#059669">¥<?= e(number_format((float) $summary['paid_amount'], 2)) ?></div>
    </div>
    <div class="kit-card" style="padding:14px">
        <div class="kit-text-muted kit-fs-sub">待回款金额</div>
        <div style="font-size:1.35rem;font-weight:700;color:#D97706">¥<?= e(number_format((float) $summary['unpaid_amount'], 2)) ?></div>
    </div>
    <a class="kit-card" style="padding:14px;text-decoration:none" href="<?= e(url('/contracts', ['expiring' => '1'])) ?>">
        <div class="kit-text-muted kit-fs-sub">30 天内到期</div>
        <div style="font-size:1.35rem;font-weight:700;color:#DC2626"><?= (int) $summary['expiring_30d'] ?> 份</div>
    </a>
</div>

<form class="kit-card kit-mb-4" method="get" action="<?= e(url('/contracts')) ?>">
    <div class="kit-card-body kit-filter-bar">
        <div class="kit-f-item">
            <label>关键词</label>
            <input class="kit-form-control" type="text" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="编号 / 名称 / 客户">
        </div>
        <div class="kit-f-item">
            <label>状态</label>
            <select class="kit-form-select" name="status">
                <option value="">全部状态</option>
                <?php foreach (Contract::STATUS_LABELS as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= ($filters['status'] ?? '') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kit-f-item">
            <label>到期筛选</label>
            <select class="kit-form-select" name="expiring">
                <option value="">全部</option>
                <option value="1" <?= !empty($filters['expiring']) ? 'selected' : '' ?>>30 天内到期</option>
            </select>
        </div>
        <div class="kit-f-actions">
            <button class="kit-btn kit-btn-primary" type="submit">查询</button>
            <a class="kit-btn" href="<?= e(url('/contracts')) ?>">重置</a>
        </div>
    </div>
</form>

<div class="kit-card">
    <div class="kit-card-body kit-tight">
        <?php if (!$items): ?>
            <div class="kit-empty"><div class="kit-big">📄</div>暂无合同记录</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <th>合同</th>
                        <th class="kit-nowrap">客户</th>
                        <th class="kit-nowrap">状态</th>
                        <th class="kit-nowrap">合同总额</th>
                        <th class="kit-nowrap">已回款</th>
                        <th class="kit-nowrap">到期日期</th>
                        <th class="kit-nowrap">负责人</th>
                        <th class="kit-nowrap">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td>
                                <a class="kit-cell-main" href="<?= e(url('/contracts/' . (int) $row['id'])) ?>"><?= e($row['title']) ?></a>
                                <div class="kit-cell-sub kit-mono"><?= e($row['contract_no']) ?></div>
                            </td>
                            <td class="kit-nowrap">
                                <?php if (!empty($row['customer_id'])): ?>
                                    <a href="<?= e(url('/customers/' . (int) $row['customer_id'])) ?>"><?= e($row['customer_name'] ?: ('#' . (int) $row['customer_id'])) ?></a>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td class="kit-nowrap"><?= Contract::statusBadge((string) $row['status']) ?></td>
                            <td class="kit-mono kit-nowrap">¥<?= e(number_format((float) $row['total_amount'], 2)) ?></td>
                            <td class="kit-mono kit-nowrap">¥<?= e(number_format((float) $row['paid_amount'], 2)) ?></td>
                            <td class="kit-nowrap"><?= e($row['end_date'] ?: '—') ?></td>
                            <td class="kit-nowrap"><?= e($row['owner_name'] ?: '—') ?></td>
                            <td class="kit-nowrap">
                                <a class="kit-btn kit-btn-sm" href="<?= e(url('/contracts/' . (int) $row['id'])) ?>">详情</a>
                                <?php if ($canManage): ?>
                                    <a class="kit-btn kit-btn-sm" href="<?= e(url('/contracts/' . (int) $row['id'] . '/edit')) ?>">编辑</a>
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
