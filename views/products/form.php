<?php
/**
 * 产品新增 / 编辑表单
 * @var array|null $product
 * @var array $categories
 * @var array $errors
 */
$isEdit = $product !== null;
$val = static function (string $key, $default = '') use ($product) {
    return old($key, $product[$key] ?? $default);
};
?>
<div class="kit-page-head">
    <h1><?= $isEdit ? '编辑产品' : '新增产品' ?></h1>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/products')) ?>">返回列表</a>
</div>

<div class="kit-card kit-max-w-640">
    <div class="kit-card-body">
        <form method="post" action="<?= e(url($isEdit ? '/products/' . (int) $product['id'] : '/products')) ?>">
            <?= csrf_field() ?>
            <div class="kit-form-grid">
                <div class="kit-form-group kit-full">
                    <label>产品名称 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" type="text" name="name" value="<?= e((string) $val('name')) ?>" required maxlength="120">
                    <?php if (!empty($errors['name'])): ?><div class="kit-form-error"><?= e($errors['name']) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>产品编码 / SKU</label>
                    <input class="kit-form-control" type="text" name="code" value="<?= e((string) $val('code')) ?>" maxlength="60" placeholder="如：PROD-001">
                </div>
                <div class="kit-form-group">
                    <label>产品分类</label>
                    <input class="kit-form-control" type="text" name="category" list="prod-cat-list" value="<?= e((string) $val('category')) ?>" maxlength="60" placeholder="如：软件套餐 / 服务">
                    <datalist id="prod-cat-list">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="kit-form-group">
                    <label>标准单价（元）</label>
                    <input class="kit-form-control <?= isset($errors['price']) ? 'is-invalid' : '' ?>" type="number" step="0.01" min="0" name="price" value="<?= e((string) $val('price', '0')) ?>">
                    <?php if (!empty($errors['price'])): ?><div class="kit-form-error"><?= e($errors['price']) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>单位</label>
                    <input class="kit-form-control" type="text" name="unit" value="<?= e((string) $val('unit', '套')) ?>" maxlength="20" placeholder="套 / 年 / 个 / 次">
                </div>
                <div class="kit-form-group">
                    <label>状态</label>
                    <select class="kit-form-select" name="status">
                        <option value="1" <?= (int) $val('status', 1) === 1 ? 'selected' : '' ?>>上架中</option>
                        <option value="0" <?= (int) $val('status', 1) === 0 ? 'selected' : '' ?>>已下架</option>
                    </select>
                </div>
                <div class="kit-form-group kit-full">
                    <label>产品说明</label>
                    <textarea class="kit-form-control" name="description" rows="3" placeholder="规格、包含服务、交付周期等"><?= e((string) $val('description')) ?></textarea>
                </div>
            </div>
            <div class="kit-mt-4">
                <button class="kit-btn kit-btn-primary" type="submit"><?= $isEdit ? '保存修改' : '确认添加' ?></button>
                <a class="kit-btn" href="<?= e(url('/products')) ?>">取消</a>
            </div>
        </form>
    </div>
</div>
