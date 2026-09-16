<?php
/**
 * 个人中心
 */
$permissions = \App\Support\Acl::permissions();
$permLabels  = \App\Support\Acl::allPermissions();
?>
<div class="page-head">
    <h1>个人中心</h1>
    <span class="sub"><?= e($user['real_name']) ?> · <?= e($user['role_name'] ?? '') ?> · <?= e($user['department_name'] ?? '未分配部门') ?></span>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error"><?= e(implode('；', $errors)) ?></div>
<?php endif; ?>

<div class="grid grid-4" style="margin-bottom:16px">
    <div class="stat blue"><div class="accent"></div><div class="label">我的客资</div><div class="value"><?= (int) $stats['total'] ?></div><div class="hint">进行中 <?= (int) $stats['following'] ?> 条</div></div>
    <div class="stat green"><div class="accent"></div><div class="label">成交客资</div><div class="value"><?= (int) $stats['deal'] ?></div><div class="hint">转化率 <?= $stats['total'] > 0 ? round($stats['deal'] / $stats['total'] * 100, 1) : 0 ?>%</div></div>
    <div class="stat violet"><div class="accent"></div><div class="label">累计跟进</div><div class="value"><?= (int) $stats['followups'] ?></div><div class="hint">今日 <?= (int) $stats['today'] ?> 条</div></div>
    <div class="stat amber"><div class="accent"></div><div class="label">今日已领客资</div><div class="value"><?= (int) $claimedToday ?> / <?= (int) $claimLimit ?></div><div class="hint">公海池每日领取上限</div></div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card">
            <div class="card-head"><span>基本资料</span></div>
            <div class="card-body">
                <form method="post" action="<?= e(url('/profile')) ?>" data-ajax="stay">
                    <?= csrf_field() ?>
                    <div class="form-grid">
                        <div class="field">
                            <label>登录账号</label>
                            <input type="text" value="<?= e($user['username']) ?>" disabled>
                            <div class="tip">账号由管理员分配，不可修改</div>
                        </div>
                        <div class="field">
                            <label>姓名 <span class="req">*</span></label>
                            <input type="text" name="real_name" value="<?= e($user['real_name']) ?>" required maxlength="30">
                        </div>
                        <div class="field">
                            <label>手机号</label>
                            <input type="text" name="phone" value="<?= e($user['phone']) ?>" maxlength="20">
                        </div>
                        <div class="field">
                            <label>邮箱</label>
                            <input type="email" name="email" value="<?= e($user['email']) ?>" maxlength="100">
                        </div>
                    </div>
                    <button class="btn btn-primary mt-16" type="submit">保存资料</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><span>修改密码</span></div>
            <div class="card-body">
                <form method="post" action="<?= e(url('/profile/password')) ?>" data-ajax="redirect">
                    <?= csrf_field() ?>
                    <div class="form-grid">
                        <div class="field full">
                            <label>原密码 <span class="req">*</span></label>
                            <input type="password" name="old_password" required autocomplete="current-password">
                        </div>
                        <div class="field">
                            <label>新密码 <span class="req">*</span></label>
                            <input type="password" name="password" required minlength="6" autocomplete="new-password">
                        </div>
                        <div class="field">
                            <label>确认新密码 <span class="req">*</span></label>
                            <input type="password" name="password_confirmation" required minlength="6" autocomplete="new-password">
                        </div>
                    </div>
                    <button class="btn btn-primary mt-16" type="submit">修改密码</button>
                    <span class="text-muted" style="font-size:12.5px;margin-left:10px">修改成功后需要重新登录</span>
                </form>
            </div>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-head"><span>我的权限</span></div>
            <div class="card-body">
                <div class="kv-list">
                    <div class="kv"><span class="k">数据范围</span><span class="v"><?= e(\App\Support\Acl::scopeLabel()) ?></span></div>
                    <div class="kv"><span class="k">所属角色</span><span class="v"><?= e($user['role_name'] ?? '—') ?></span></div>
                    <div class="kv"><span class="k">所属部门</span><span class="v"><?= e($user['department_name'] ?? '未分配') ?></span></div>
                    <div class="kv"><span class="k">最后登录</span><span class="v"><?= e(human_time($user['last_login_at'])) ?></span></div>
                </div>
                <div class="divider"></div>
                <?php if (in_array('*', $permissions, true)): ?>
                    <div class="alert alert-info" style="margin:0">超级管理员，拥有系统全部权限。</div>
                <?php else: ?>
                    <div class="flex flex-wrap" style="gap:6px">
                        <?php foreach ($permissions as $permission): ?>
                            <span class="tag"><?= e($permLabels[$permission] ?? $permission) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><span>快捷入口</span></div>
            <div class="card-body">
                <div class="kv-list">
                    <div class="kv"><span class="k">我的客资</span><span class="v"><a href="<?= e(url('/customers', ['scope' => 'mine'])) ?>">查看 →</a></span></div>
                    <div class="kv"><span class="k">今日待跟进</span><span class="v"><a href="<?= e(url('/customers', ['next_to' => today(), 'sort' => 'next_asc'])) ?>">查看 →</a></span></div>
                    <div class="kv"><span class="k">公海池</span><span class="v"><a href="<?= e(url('/pool')) ?>">去领取 →</a></span></div>
                    <div class="kv"><span class="k">我的跟进记录</span><span class="v"><a href="<?= e(url('/followups', ['mine' => 1])) ?>">查看 →</a></span></div>
                </div>
            </div>
        </div>
    </div>
</div>
