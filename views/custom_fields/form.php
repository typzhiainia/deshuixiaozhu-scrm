<?php
/**
 * 新增 / 编辑自定义字段
 *
 * @var array|null $field
 * @var array $types
 * @var array $errors
 */
$isEdit = $field !== null;
$action = $isEdit ? url('/custom-fields/' . (int) $field['id']) : url('/custom-fields');

$val = static function (string $key, $default = '') use ($field) {
    $old = old($key, null);
    if ($old !== null) {
        return $old;
    }
    return $field[$key] ?? $default;
};
$err = static fn(string $key) => $errors[$key] ?? '';

$optionsText = old('options_text', null);
if ($optionsText === null) {
    $optionsText = $isEdit ? implode("\n", \App\Models\CustomField::parseOptions($field)) : '';
}
$currentType = (string) $val('field_type', 'text');
?>
<div class="kit-page-head">
    <h1><?= $isEdit ? '编辑自定义字段' : '新增自定义字段' ?></h1>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/custom-fields')) ?>">返回</a>
</div>

<?php if ($errors): ?>
    <div class="kit-alert kit-alert-error">表单校验未通过，请检查下方提示。</div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <div class="kit-card">
        <div class="kit-card-head">字段配置</div>
        <div class="kit-card-body">
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>字段名称 <span class="kit-req">*</span></label>
                    <input type="text" name="label" class="kit-form-control <?= $err('label') ? 'is-invalid' : '' ?>"
                           value="<?= e($val('label')) ?>" required maxlength="80" placeholder="如：预算范围、预约时间、意向车型">
                    <?php if ($err('label')): ?><div class="kit-form-error"><?= e($err('label')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>字段标识 Key <span class="kit-text-muted">（选填，留空自动生成）</span></label>
                    <input type="text" name="field_key" class="kit-form-control <?= $err('field_key') ? 'is-invalid' : '' ?>"
                           value="<?= e($val('field_key')) ?>" maxlength="48" placeholder="如：budget_range（仅限小写字母、数字、下划线）">
                    <?php if ($err('field_key')): ?><div class="kit-form-error"><?= e($err('field_key')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>字段类型 <span class="kit-req">*</span></label>
                    <select name="field_type" id="cf-type-select" class="kit-form-select <?= $err('field_type') ? 'is-invalid' : '' ?>">
                        <?php foreach ($types as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $currentType === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err('field_type')): ?><div class="kit-form-error"><?= e($err('field_type')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>排序值</label>
                    <input type="number" name="sort_order" class="kit-form-control" value="<?= (int) $val('sort_order', 0) ?>">
                    <div class="kit-chart-tip">数值越小越靠前</div>
                </div>
                <div class="kit-form-group kit-full">
                    <label>输入提示（Placeholder）</label>
                    <input type="text" name="placeholder" class="kit-form-control" value="<?= e($val('placeholder')) ?>" maxlength="160" placeholder="选填，显示在输入框内的引导文字">
                </div>
                <div class="kit-form-group kit-full" id="cf-options-wrap">
                    <label>选项列表 <span class="kit-text-muted">（下拉单选 / 单选框 / 多选必填，每行一个或用逗号分隔）</span></label>
                    <textarea name="options_text" rows="5" class="kit-form-control <?= $err('options_text') ? 'is-invalid' : '' ?>"
                              placeholder="例如：&#10;1万以下&#10;1-5万&#10;5-20万&#10;20万以上"><?= e($optionsText) ?></textarea>
                    <?php if ($err('options_text')): ?><div class="kit-form-error"><?= e($err('options_text')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="is_required" value="1" <?= !empty($val('is_required', 0)) ? 'checked' : '' ?>>
                        <span>设为必填项</span>
                    </label>
                </div>
                <div class="kit-form-group">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="show_in_list" value="1" <?= !empty($val('show_in_list', 0)) ? 'checked' : '' ?>>
                        <span>在客户列表与导出 CSV 中显示</span>
                    </label>
                </div>
                <div class="kit-form-group">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="status" value="1" <?= !empty($val('status', 1)) ? 'checked' : '' ?>>
                        <span>立即启用</span>
                    </label>
                </div>
            </div>
        </div>
    </div>

    <div class="kit-d-flex kit-gap-2">
        <button type="submit" class="kit-btn kit-btn-primary"><?= $isEdit ? '保存修改' : '添加字段' ?></button>
        <a class="kit-btn" href="<?= e(url('/custom-fields')) ?>">取消</a>
    </div>
</form>

<script>
(function () {
    var sel = document.getElementById('cf-type-select');
    var wrap = document.getElementById('cf-options-wrap');
    if (!sel || !wrap) return;
    function sync() {
        var show = sel.value === 'select' || sel.value === 'radio' || sel.value === 'multiselect';
        wrap.style.display = show ? '' : 'none';
    }
    sel.addEventListener('change', sync);
    sync();
})();
</script>
