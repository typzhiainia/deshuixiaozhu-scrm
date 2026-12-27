<?php
/**
 * 合同详情页
 * @var array $contract
 * @var array $items
 * @var bool $canManage
 */
use App\Models\Contract;

$totalAmt = (float) $contract['total_amount'];
$paidAmt = (float) $contract['paid_amount'];
$unpaidAmt = max(0.0, $totalAmt - $paidAmt);
?>
<div class="kit-page-head">
    <h1><?= e($contract['title']) ?></h1>
    <span class="kit-sub kit-mono"><?= e($contract['contract_no']) ?></span>
    <?= Contract::statusBadge((string) $contract['status']) ?>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/contracts')) ?>">返回列表</a>
    <?php if ($canManage): ?>
        <a class="kit-btn" href="<?= e(url('/contracts/' . (int) $contract['id'] . '/edit')) ?>">编辑</a>
        <form method="post" action="<?= e(url('/contracts/' . (int) $contract['id'] . '/delete')) ?>" style="display:inline" data-confirm="确认删除该合同及其产品明细？">
            <?= csrf_field() ?>
            <button class="kit-btn kit-btn-danger" type="submit">删除</button>
        </form>
    <?php endif; ?>
</div>

<div class="kit-grid kit-grid-side">
    <div>
        <div class="kit-card kit-mb-4">
            <div class="kit-card-head">基本信息</div>
            <div class="kit-card-body">
                <div class="kit-row-item"><span class="kit-k">关联客户</span><span class="kit-v">
                    <?php if (!empty($contract['customer_id'])): ?>
                        <a href="<?= e(url('/customers/' . (int) $contract['customer_id'])) ?>"><?= e($contract['customer_name'] ?: ('#' . (int) $contract['customer_id'])) ?></a>
                    <?php else: ?>—<?php endif; ?>
                </span></div>
                <div class="kit-row-item"><span class="kit-k">负责人</span><span class="kit-v"><?= e($contract['owner_name'] ?: '—') ?></span></div>
                <div class="kit-row-item"><span class="kit-k">合同总额</span><span class="kit-v kit-mono">¥<?= e(number_format($totalAmt, 2)) ?></span></div>
                <div class="kit-row-item"><span class="kit-k">已回款</span><span class="kit-v kit-mono" style="color:#059669">¥<?= e(number_format($paidAmt, 2)) ?></span></div>
                <div class="kit-row-item"><span class="kit-k">待回款</span><span class="kit-v kit-mono" style="color:#D97706">¥<?= e(number_format($unpaidAmt, 2)) ?></span></div>
                <div class="kit-row-item"><span class="kit-k">签约日期</span><span class="kit-v"><?= e($contract['sign_date'] ?: '—') ?></span></div>
                <div class="kit-row-item"><span class="kit-k">有效期</span><span class="kit-v"><?= e(($contract['start_date'] ?: '—') . ' 至 ' . ($contract['end_date'] ?: '—')) ?></span></div>
                <div class="kit-row-item"><span class="kit-k">备注</span><span class="kit-v"><?= e($contract['remark'] ?: '—') ?></span></div>
            </div>
        </div>

        <div class="kit-card">
            <div class="kit-card-head">产品明细（<?= count($items) ?>）</div>
            <div class="kit-card-body kit-tight">
                <?php if (!$items): ?>
                    <div class="kit-empty">暂无产品明细</div>
                <?php else: ?>
                    <div class="kit-table-wrap">
                        <table class="kit-table">
                            <thead>
                            <tr><th>产品名称</th><th>单价</th><th>数量</th><th>单位</th><th>小计</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td><?= e($it['product_name']) ?></td>
                                    <td class="kit-mono">¥<?= e(number_format((float) $it['unit_price'], 2)) ?></td>
                                    <td class="kit-mono"><?= e((string) $it['quantity']) ?></td>
                                    <td><?= e($it['unit'] ?: '套') ?></td>
                                    <td class="kit-mono">¥<?= e(number_format((float) $it['amount'], 2)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($canManage): ?>
    <div>
        <div class="kit-card">
            <div class="kit-card-head">登记回款</div>
            <div class="kit-card-body">
                <form method="post" action="<?= e(url('/contracts/' . (int) $contract['id'] . '/payment')) ?>">
                    <?= csrf_field() ?>
                    <div class="kit-form-group">
                        <label>本次回款金额（元）</label>
                        <input class="kit-form-control" type="number" step="0.01" min="0.01" name="amount" required placeholder="待回款 ¥<?= e(number_format($unpaidAmt, 2)) ?>">
                    </div>
                    <button class="kit-btn kit-btn-primary kit-mt-3" type="submit">确认登记回款</button>
                </form>
                <div class="kit-chart-tip kit-mt-2">累计回款达到合同总额后，执行中的合同会自动标记为「已完成」。</div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
