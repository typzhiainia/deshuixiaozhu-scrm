<?php
/**
 * 安装向导
 *
 * @var string $dbDriver
 * @var array $errors
 * @var array|null $logs
 */
$done = !empty($logs);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>系统安装 · <?= e(config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= e(url('ui-kit/css/tokens.css', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/css/tokens.css') ?: 1])) ?>">
    <link rel="stylesheet" href="<?= e(url('ui-kit/css/uikit.css', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/css/uikit.css') ?: 1])) ?>">
</head>
<body>
<div class="kit-auth-wrap">
    <div class="kit-auth-card" style="max-width:520px">
        <?php if ($done): ?>
            <h1>🎉 安装完成</h1>
            <span class="kit-desc">系统已初始化，可以开始使用了</span>
            <div class="kit-card"><div class="kit-card-body">
                <?php foreach ($logs as $line): ?>
                    <div style="padding:3px 0;color:#475569;font-size:13.5px"><?= e($line) ?></div>
                <?php endforeach; ?>
            </div></div>
            <a class="kit-btn kit-btn-primary kit-btn-block" href="<?= e(url('/')) ?>">进入工作台</a>
            <div class="kit-auth-foot">请及时修改默认密码，并妥善保管管理员账号</div>
        <?php else: ?>
            <h1>系统安装向导</h1>
            <span class="kit-desc">
                当前数据库驱动：<code><?= e(strtoupper($dbDriver)) ?></code>
                <?= $dbDriver === 'sqlite' ? '（零配置，数据文件位于 storage/crm.sqlite）' : '（请先在 config/config.php 配置 MySQL 连接）' ?>
            </span>

            <?php foreach ($errors as $error): ?>
                <div class="kit-alert kit-alert-error"><?= e($error) ?></div>
            <?php endforeach; ?>

            <form method="post" action="<?= e(url('/install')) ?>">
                <?= csrf_field() ?>
                <div class="kit-form-grid">
                    <div class="kit-form-group">
                        <label>管理员账号 <span class="kit-req">*</span></label>
                        <input class="kit-form-control" type="text" name="admin_username" value="<?= e(old('admin_username', 'admin')) ?>" required type="text" name="admin_username" value="<?= e(old('admin_username', 'admin')) ?>" required>
                        <div class="kit-chart-tip">3~20 位字母、数字或下划线</div>
                    </div>
                    <div class="kit-form-group">
                        <label>管理员姓名</label>
                        <input class="kit-form-control" type="text" name="admin_name" value="<?= e(old('admin_name', '系统管理员')) ?>" type="text" name="admin_name" value="<?= e(old('admin_name', '系统管理员')) ?>">
                    </div>
                    <div class="kit-form-group kit-full">
                        <label>管理员密码 <span class="kit-req">*</span></label>
                        <input class="kit-form-control" type="password" name="admin_password" required minlength="6" placeholder="至少 6 位" type="password" name="admin_password" required minlength="6" placeholder="至少 6 位">
                    </div>
                    <div class="kit-form-group kit-full">
                        <label class="kit-check-line">
                            <input type="checkbox" name="demo" value="1" <?= old('demo') === false ? 'checked' : '' ?>>
                            同时生成演示数据（推荐，便于查看报表效果）
                        </label>
                    </div>
                    <div class="kit-full">
                        <button type="submit" class="kit-btn kit-btn-primary kit-btn-block">开始安装</button>
                    </div>
                </div>
            </form>

            <div class="kit-hint-panel">
                安装过程将创建：部门、3 个内置角色（系统管理员 / 销售主管 / 销售顾问）、管理员账号；
                勾选演示数据后还会生成 6 个员工账号与 80 条示例客资。
            </div>
        <?php endif; ?>
    </div>
</div>
<?php clear_old(); ?>
</body>
</html>
