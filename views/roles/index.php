<?php
/**
 * 角色与权限
 */
use App\Models\Role;
?>
<div class="kit-page-head">
    <h1>角色权限</h1>
    <span class="kit-sub">权限点决定可执行的操作，数据范围决定可见的客资范围（全部 &gt; 本部门 &gt; 本人）</span>
</div>

<?php if (!empty($errors)): ?>
    <div class="kit-alert kit-alert-error"><?= e(implode('；', $errors)) ?></div>
<?php endif; ?>

<div class="kit-grid kit-grid-2">
    <?php foreach ($roles as $role): ?>
        <?php
        $perms = Role::permissionsOf($role);
        $isSuper = in_array('*', $perms, true);
        $scopeText = $isSuper || in_array('data.all', $perms, true)
            ? '全部数据'
            : (in_array('data.dept', $perms, true) ? '本部门数据' : '本人数据');
        ?>
        <div class="kit-card">
            <div class="kit-card-head">
                <span><?= e($role['name']) ?></span>
                <span class="kit-tag"><?= e($role['code']) ?></span>
                <div class="kit-spacer"></div>
                <span class="kit-badge kit-badge-primary"><?= e($scopeText) ?></span>
                <span class="kit-tag"><?= (int) $role['user_count'] ?> 人</span>
            </div>
            <div class="kit-card-body">
                <p class="kit-text-soft" style="margin:0 0 12px;font-size:13px"><?= e($role['description'] ?: '—') ?></p>

                <form method="post" action="<?= e(url('/roles/' . $role['id'])) ?>" data-ajax="reload">
                    <?= csrf_field() ?>
                    <div class="kit-form-grid">
                        <div class="kit-form-group">
                            <label>角色名称</label>
                            <input class="kit-form-control" type="text" name="name" value="<?= e($role['name']) ?>" required maxlength="30" type="text" name="name" value="<?= e($role['name']) ?>" required maxlength="30">
                        </div>
                        <div class="kit-form-group">
                            <label>角色说明</label>
                            <input class="kit-form-control" type="text" name="description" value="<?= e($role['description']) ?>" maxlength="255" type="text" name="description" value="<?= e($role['description']) ?>" maxlength="255">
                        </div>
                    </div>

                    <?php if ($isSuper): ?>
                        <div class="kit-alert kit-alert-info kit-mt-4" style="margin-bottom:0">
                            该角色为超级管理员，拥有系统全部权限（<code>*</code>），不可修改权限项。
                        </div>
                    <?php else: ?>
                        <?php foreach ($permissions as $groupName => $items): ?>
                            <div class="kit-section-title"><?= e($groupName) ?></div>
                            <div class="kit-check-tiles">
                                <?php foreach ($items as $key => $label): ?>
                                    <label>
                                        <input type="checkbox" name="permissions[]" value="<?= e($key) ?>"
                                            <?= in_array($key, $perms, true) ? 'checked' : '' ?>>
                                        <span><?= e($label) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <div class="kit-d-flex kit-align-center kit-gap-2 kit-mt-4">
                        <button class="kit-btn kit-btn-primary kit-btn-sm" type="submit">保存权限</button>
                        <?php if ((int) $role['is_system'] === 0): ?>
                            <button class="kit-btn kit-btn-sm kit-btn-danger" type="submit"
                                    formaction="<?= e(url('/roles/' . $role['id'] . '/delete')) ?>"
                                    data-confirm="确认删除该角色？该角色下的员工将失去对应权限。"
                                    data-confirm-title="删除角色" data-confirm-ok="删除" data-confirm-danger>删除角色</button>
                        <?php else: ?>
                            <span class="kit-text-muted" style="font-size:12px">内置角色不可删除</span>
                        <?php endif; ?>
                        <?php if (in_array('data.all', $perms, true)): ?>
                            <span class="kit-text-muted" style="font-size:12px">当前可见全部员工数据</span>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="kit-card">
        <div class="kit-card-head"><span>新增自定义角色</span></div>
        <div class="kit-card-body">
            <form method="post" action="<?= e(url('/roles')) ?>" data-ajax="reload">
                <?= csrf_field() ?>
                <div class="kit-form-grid">
                    <div class="kit-form-group">
                        <label>角色名称 <span class="kit-req">*</span></label>
                        <input class="kit-form-control" type="text" name="name" value="<?= e(old('name')) ?>" required maxlength="30" placeholder="如：电销专员" type="text" name="name" value="<?= e(old('name')) ?>" required maxlength="30" placeholder="如：电销专员">
                    </div>
                    <div class="kit-form-group">
                        <label>角色标识 <span class="kit-req">*</span></label>
                        <input class="kit-form-control" type="text" name="code" value="<?= e(old('code')) ?>" required maxlength="20" placeholder="如：telesales" type="text" name="code" value="<?= e(old('code')) ?>" required maxlength="20" placeholder="如：telesales">
                        <div class="kit-chart-tip">3~20 位字母、数字或下划线，创建后不可修改</div>
                    </div>
                    <div class="kit-form-group kit-full">
                        <label>角色说明</label>
                        <input class="kit-form-control" type="text" name="description" maxlength="255" type="text" name="description" maxlength="255">
                    </div>
                </div>

                <?php foreach ($permissions as $groupName => $items): ?>
                    <div class="kit-section-title"><?= e($groupName) ?></div>
                    <div class="kit-check-tiles">
                        <?php foreach ($items as $key => $label): ?>
                            <label>
                                <input type="checkbox" name="permissions[]" value="<?= e($key) ?>">
                                <span><?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>

                <button class="kit-btn kit-btn-primary kit-mt-4" type="submit">创建角色</button>
            </form>
        </div>
    </div>
</div>
