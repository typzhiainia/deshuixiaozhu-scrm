<?php
/**
 * 编辑员工
 *
 * @var array $user
 * @var array $roles
 * @var array $departments
 * @var bool $isDeptScope
 * @var array $errors
 */
$val = static function (string $field, $default = '') use ($user) {
    $old = old($field, null);
    if ($old !== null) {
        return $old;
    }
    return $user[$field] ?? $default;
};
$err = static fn(string $field) => $errors[$field] ?? '';
?>
<div class="kit-page-head">
    <h1>编辑员工</h1>
    <span class="kit-sub"><?= e($user['username']) ?><?= $isDeptScope ? ' · 部门管理者仅可调整本部门员工' : '' ?></span>
    <div class="kit-spacer"></div>
    <a class="kit-btn" href="<?= e(url('/users')) ?>">返回列表</a>
</div>

<?php if ($errors): ?>
    <div class="kit-alert kit-alert-error">表单校验未通过，请检查下方标记的字段。</div>
<?php endif; ?>

<form method="post" action="<?= e(url('/users/' . $user['id'])) ?>" data-ajax="redirect">
    <?= csrf_field() ?>
    <div class="kit-card">
        <div class="kit-card-head">账号信息</div>
        <div class="kit-card-body">
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>登录账号</label>
                    <input class="kit-form-control" type="text" value="<?= e($user['username']) ?>" disabled>
                    <div class="kit-chart-tip">登录账号创建后不可修改</div>
                </div>
                <div class="kit-form-group">
                    <label>员工姓名 <span class="kit-req">*</span></label>
                    <input class="kit-form-control <?= $err('real_name') ? 'is-invalid' : '' ?>"
                           type="text" name="real_name" value="<?= e($val('real_name')) ?>" required maxlength="30">
                    <?php if ($err('real_name')): ?><div class="kit-form-error"><?= e($err('real_name')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>重置密码</label>
                    <input class="kit-form-control <?= $err('password') ? 'is-invalid' : '' ?>"
                           type="password" name="password" placeholder="留空则不修改" autocomplete="new-password">
                    <div class="kit-chart-tip">至少 <?= (int) config('security.password_min', 6) ?> 位</div>
                    <?php if ($err('password')): ?><div class="kit-form-error"><?= e($err('password')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>所属角色 <span class="kit-req">*</span></label>
                    <select class="kit-form-select <?= $err('role_id') ? 'is-invalid' : '' ?>" name="role_id" required>
                        <?php foreach ($roles as $id => $name): ?>
                            <option value="<?= (int) $id ?>" <?= (string) $val('role_id') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err('role_id')): ?><div class="kit-form-error"><?= e($err('role_id')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>所属部门</label>
                    <?php if ($isDeptScope): ?>
                        <?php foreach ($departments as $id => $name): ?>
                            <?php if ((string) $val('department_id') === (string) $id): ?>
                                <input class="kit-form-control" type="text" value="<?= e($name) ?>" disabled>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <div class="kit-chart-tip">部门管理者不能调整员工部门</div>
                    <?php else: ?>
                        <select class="kit-form-select" name="department_id">
                            <option value="">未分配</option>
                            <?php foreach ($departments as $id => $name): ?>
                                <option value="<?= (int) $id ?>" <?= (string) $val('department_id') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="kit-chart-tip">调整部门后，员工名下客资的归属部门会同步更新</div>
                    <?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>账号状态</label>
                    <select class="kit-form-select" name="status">
                        <option value="1" <?= (string) $val('status', 1) === '1' ? 'selected' : '' ?>>启用</option>
                        <option value="0" <?= (string) $val('status', 1) === '0' ? 'selected' : '' ?>>停用</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="kit-card">
        <div class="kit-card-head">联系方式与业务参数</div>
        <div class="kit-card-body">
            <div class="kit-form-grid">
                <div class="kit-form-group">
                    <label>手机号</label>
                    <input class="kit-form-control <?= $err('phone') ? 'is-invalid' : '' ?>"
                           type="text" name="phone" value="<?= e($val('phone')) ?>" maxlength="20">
                    <?php if ($err('phone')): ?><div class="kit-form-error"><?= e($err('phone')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>邮箱</label>
                    <input class="kit-form-control <?= $err('email') ? 'is-invalid' : '' ?>"
                           type="email" name="email" value="<?= e($val('email')) ?>" maxlength="100">
                    <?php if ($err('email')): ?><div class="kit-form-error"><?= e($err('email')) ?></div><?php endif; ?>
                </div>
                <div class="kit-form-group">
                    <label>每日领取上限</label>
                    <input class="kit-form-control" type="number" name="max_claim_per_day"
                           value="<?= e($val('max_claim_per_day', '')) ?>" min="0" max="200" placeholder="留空使用系统默认">
                    <div class="kit-chart-tip">系统默认 <?= (int) config('business.claim_limit_per_day', 5) ?> 条/天</div>
                </div>
            </div>
        </div>
    </div>

    <div class="kit-d-flex kit-align-center kit-gap-2">
        <button type="submit" class="kit-btn kit-btn-primary">保存修改</button>
        <a class="kit-btn" href="<?= e(url('/users')) ?>">取消</a>
    </div>
</form>
