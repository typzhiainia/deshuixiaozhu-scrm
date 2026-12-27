<?php
/**
 * 合同新增 / 编辑表单
 * @var array $contract
 * @var array $items
 * @var array $products
 * @var array $customers
 * @var array $errors
 */
use App\Models\Contract;

$isEdit = !empty($contract['id']);
$val = static function (string $key, $default = '') use ($contract) {
    return old($key, $contract[$key] ?? $default);
};
?>
<div class="kit-page-head">
    <h1><?= $isEdit ? '编辑合同' : '新建合同' ?></h1>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url($isEdit ? '/contracts/' . (int) $contract['id'] : '/contracts')) ?>">返回</a>
</div>

<div class="kit-card">
    <div class="kit-card-body">
        <form method="post" action="<?= e(url($isEdit ? '/contracts/' . (int) $contract['id'] : '/contracts')) ?>">
            <?= csrf_field() ?>
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>合同编号 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= isset($errors['contract_no']) ? 'is-invalid' : '' ?>" type="text" name="contract_no" value="<?= e((string) $val('contract_no')) ?>" required>
                    <?php if (!empty($errors['contract_no'])): ?><div class="kit-form-error"><?= e($errors['contract_no']) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>合同名称 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>" type="text" name="title" value="<?= e((string) $val('title')) ?>" required placeholder="如：XX公司年度服务合同">
                    <?php if (!empty($errors['title'])): ?><div class="kit-form-error"><?= e($errors['title']) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>关联客户</label>
                    <select class="kit-form-select" name="customer_id">
                        <option value="">暂不关联</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $val('customer_id', 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?><?= !empty($c['company']) ? '（' . e($c['company']) . '）' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="kit-form-group">
                    <label>合同状态</label>
                    <select class="kit-form-select" name="status">
                        <?php foreach (Contract::STATUS_LABELS as $k => $lbl): ?>
                            <option value="<?= e($k) ?>" <?= (string) $val('status', 'active') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="kit-form-group">
                    <label>合同总额（元，留空/0 则按产品明细自动汇总）</label>
                    <input class="kit-form-control" type="number" step="0.01" min="0" name="total_amount" value="<?= e((string) $val('total_amount', '0')) ?>">
                </div>
                <div class="kit-form-group">
                    <label>已回款金额（元）</label>
                    <input class="kit-form-control" type="number" step="0.01" min="0" name="paid_amount" value="<?= e((string) $val('paid_amount', '0')) ?>">
                </div>
                <div class="kit-form-group">
                    <label>签约日期</label>
                    <input class="kit-form-control" type="date" name="sign_date" value="<?= e((string) $val('sign_date')) ?>">
                </div>
                <div class="kit-form-group">
                    <label>生效日期</label>
                    <input class="kit-form-control" type="date" name="start_date" value="<?= e((string) $val('start_date')) ?>">
                </div>
                <div class="kit-form-group">
                    <label>到期日期</label>
                    <input class="kit-form-control" type="date" name="end_date" value="<?= e((string) $val('end_date')) ?>">
                </div>
                <div class="kit-form-group kit-full">
                    <label>备注</label>
                    <textarea class="kit-form-control" name="remark" rows="2" placeholder="付款节点、开票要求、交付说明等"><?= e((string) $val('remark')) ?></textarea>
                </div>
            </div>

            <div class="kit-mt-4">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px">
                    <strong>产品明细</strong>
                    <button class="kit-btn kit-btn-sm" type="button" id="add-item-btn">+ 添加一行产品</button>
                </div>
                <div class="kit-table-wrap">
                    <table class="kit-table" id="contract-items-table">
                        <thead>
                        <tr>
                            <th>选择产品</th>
                            <th>产品名称</th>
                            <th>单价</th>
                            <th>数量</th>
                            <th>单位</th>
                            <th>操作</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php $rows = $items ?: [['product_id' => '', 'product_name' => '', 'unit_price' => '', 'quantity' => '1', 'unit' => '套']]; ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <select class="kit-form-select prod-pick" name="item_product_id[]">
                                        <option value="">自定义</option>
                                        <?php foreach ($products as $p): ?>
                                            <option value="<?= (int) $p['id'] ?>"
                                                    data-name="<?= e($p['name']) ?>"
                                                    data-price="<?= e((string) $p['price']) ?>"
                                                    data-unit="<?= e((string) ($p['unit'] ?: '套')) ?>"
                                                <?= (int) ($row['product_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>>
                                                <?= e($p['name']) ?>（¥<?= e((string) $p['price']) ?>）
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input class="kit-form-control" type="text" name="item_product_name[]" value="<?= e((string) ($row['product_name'] ?? '')) ?>" placeholder="产品名称"></td>
                                <td><input class="kit-form-control" type="number" step="0.01" min="0" name="item_unit_price[]" value="<?= e((string) ($row['unit_price'] ?? '')) ?>" placeholder="0.00"></td>
                                <td><input class="kit-form-control" type="number" step="0.01" min="0" name="item_quantity[]" value="<?= e((string) ($row['quantity'] ?? '1')) ?>"></td>
                                <td><input class="kit-form-control" type="text" name="item_unit[]" value="<?= e((string) ($row['unit'] ?? '套')) ?>" style="width:70px"></td>
                                <td><button class="kit-btn kit-btn-sm" type="button" onclick="this.closest('tr').remove()">删</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="kit-mt-4">
                <button class="kit-btn kit-btn-primary" type="submit"><?= $isEdit ? '保存修改' : '创建合同' ?></button>
                <a class="kit-btn" href="<?= e(url('/contracts')) ?>">取消</a>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    function bindPick(row) {
        var sel = row.querySelector('.prod-pick');
        if (!sel) return;
        sel.addEventListener('change', function () {
            var opt = sel.options[sel.selectedIndex];
            if (!opt || !opt.value) return;
            row.querySelector('[name="item_product_name[]"]').value = opt.getAttribute('data-name') || '';
            row.querySelector('[name="item_unit_price[]"]').value = opt.getAttribute('data-price') || '';
            row.querySelector('[name="item_unit[]"]').value = opt.getAttribute('data-unit') || '套';
        });
    }
    var tbody = document.querySelector('#contract-items-table tbody');
    Array.prototype.forEach.call(tbody.querySelectorAll('tr'), bindPick);
    document.getElementById('add-item-btn').addEventListener('click', function () {
        var first = tbody.querySelector('tr');
        if (!first) return;
        var clone = first.cloneNode(true);
        Array.prototype.forEach.call(clone.querySelectorAll('input'), function (inp) {
            inp.value = inp.name === 'item_quantity[]' ? '1' : (inp.name === 'item_unit[]' ? '套' : '');
        });
        clone.querySelector('select').selectedIndex = 0;
        bindPick(clone);
        tbody.appendChild(clone);
    });
})();
</script>
