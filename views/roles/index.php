<?php
/**
 * 角色与权限
 */
use App\Models\Role;
?>
<div class="page-head">
    <h1>角色权限</h1>
    <span class="sub">权限点决定可执行的操作，数据范围决定可见的客资范围（全部 &gt; 本部门 &gt; 本人）</span>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error"><?= e(implode('；', $errors)) ?></div>
<?php endif; ?>

<div class="grid grid-2">
    <?php foreach ($roles as $role): ?>
        <?php
        $perms = Role::permissionsOf($role);
        $isSuper = in_array('*', $perms, true);
        $scopeText = $isSuper || in_array('data.all', $perms, true)
            ? '全部数据'
            : (in_array('data.dept', $perms, true) ? '本部门数据' : '本人数据');
        ?>
        <div class="card">
            <div class="card-head">
                <span><?= e($role['name']) ?></span>
                <span class="tag"><?= e($role['code']) ?></span>
                <div class="spacer"></div>
                <span class="badge badge-blue"><?= e($scopeText) ?></span>
                <span class="tag"><?= (int) $role['user_count'] ?> 人</span>
            </div>
            <div class="card-body">
                <p class="text-soft" style="margin:0 0 12px;font-size:13px"><?= e($role['description'] ?: '—') ?></p>

                <form method="post" action="<?= e(url('/roles/' . $role['id'])) ?>" data-ajax="reload">
                    <?= csrf_field() ?>
                    <div class="form-grid">
                        <div class="field">
                            <label>角色名称</label>
                            <input type="text" name="name" value="<?= e($role['name']) ?>" required maxlength="30">
                        </div>
                        <div class="field">
                            <label>角色说明</label>
                            <input type="text" name="description" value="<?= e($role['description']) ?>" maxlength="255">
                        </div>
                    </div>

                    <?php if ($isSuper): ?>
                        <div class="alert alert-info mt-16" style="margin-bottom:0">
                            该角色为超级管理员，拥有系统全部权限（<code>*</code>），不可修改权限项。
                        </div>
                    <?php else: ?>
                        <?php foreach ($permissions as $groupName => $items): ?>
                            <div class="section-title"><?= e($groupName) ?></div>
                            <div class="perm-grid">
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

                    <div class="flex mt-16">
                        <button class="btn btn-primary btn-sm" type="submit">保存权限</button>
                        <?php if ((int) $role['is_system'] === 0): ?>
                            <button class="btn btn-sm btn-danger" type="submit"
                                    formaction="<?= e(url('/roles/' . $role['id'] . '/delete')) ?>"
                                    data-confirm="确认删除该角色？该角色下的员工将失去对应权限。"
                                    data-confirm-title="删除角色" data-confirm-ok="删除" data-confirm-danger>删除角色</button>
                        <?php else: ?>
                            <span class="text-muted" style="font-size:12px">内置角色不可删除</span>
                        <?php endif; ?>
                        <?php if (in_array('data.all', $perms, true)): ?>
                            <span class="text-muted" style="font-size:12px">当前可见全部员工数据</span>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="card">
        <div class="card-head"><span>新增自定义角色</span></div>
        <div class="card-body">
            <form method="post" action="<?= e(url('/roles')) ?>" data-ajax="reload">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="field">
                        <label>角色名称 <span class="req">*</span></label>
                        <input type="text" name="name" value="<?= e(old('name')) ?>" required maxlength="30" placeholder="如：电销专员">
                    </div>
                    <div class="field">
                        <label>角色标识 <span class="req">*</span></label>
                        <input type="text" name="code" value="<?= e(old('code')) ?>" required maxlength="20" placeholder="如：telesales">
                        <div class="tip">3~20 位字母、数字或下划线，创建后不可修改</div>
                    </div>
                    <div class="field full">
                        <label>角色说明</label>
                        <input type="text" name="description" maxlength="255">
                    </div>
                </div>

                <?php foreach ($permissions as $groupName => $items): ?>
                    <div class="section-title"><?= e($groupName) ?></div>
                    <div class="perm-grid">
                        <?php foreach ($items as $key => $label): ?>
                            <label>
                                <input type="checkbox" name="permissions[]" value="<?= e($key) ?>">
                                <span><?= e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>

                <button class="btn btn-primary mt-16" type="submit">创建角色</button>
            </form>
        </div>
    </div>
</div>
