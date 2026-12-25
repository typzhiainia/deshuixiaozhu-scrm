<?php
/**
 * 登录页
 */
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="<?= e(url("favicon.svg")) ?>" type="image/svg+xml">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="login-url" content="<?= e(url('/login')) ?>">
    <title>登录 · <?= e(config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= e(url('ui-kit/css/tokens.css', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/css/tokens.css') ?: 1])) ?>">
    <link rel="stylesheet" href="<?= e(url('ui-kit/css/uikit.css', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/css/uikit.css') ?: 1])) ?>">
</head>
<body>
<div class="kit-auth-wrap">
    <div class="kit-auth-card">
        <div class="kit-auth-logo">
            <span class="kit-auth-logo-mark">
                <svg viewBox="0 0 32 32" fill="currentColor" width="22" height="22"><path d="M16 4c4.5 5.6 8 9.6 8 13.6a8 8 0 0 1-16 0C8 13.6 11.5 9.6 16 4z"/></svg>
            </span>
            <span class="kit-auth-logo-name"><?= e(config('app.short', 'CRM')) ?></span>
        </div>
        <h1><?= e(config('app.name')) ?></h1>
        <span class="kit-desc">客户资源录入 · 分配回收 · 跟进管理 · 数据统计</span>

        <?php foreach (take_flashes() as $f): ?>
            <div class="kit-alert kit-alert-<?= e($f['type'] === 'error' ? 'error' : 'info') ?>"
                 data-flash-alert="<?= e($f['type'] === 'error' ? 'error' : 'info') ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if (file_exists(BASE_PATH . '/storage/crm.sqlite') === false && config('database.driver') === 'sqlite'): ?>
            <div class="kit-alert kit-alert-warning">尚未安装数据库，<a href="<?= e(url('/install')) ?>">点击进入安装向导</a></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/login')) ?>" data-ajax="redirect">
            <?= csrf_field() ?>
            <div class="kit-form-grid">
                <div class="kit-form-group kit-full">
                    <label for="username">登录账号</label>
                    <input class="kit-form-control" type="text" id="username" name="username" value="<?= e(old('username')) ?>" autocomplete="username" autofocus required>
                </div>
                <div class="kit-form-group kit-full">
                    <label for="password">登录密码</label>
                    <input class="kit-form-control" type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <div class="kit-full">
                    <button type="submit" class="kit-btn kit-btn-primary kit-btn-block">登 录</button>
                </div>
            </div>
        </form>

        <?php if (\App\Support\Installer::hasDemoData()): ?>
            <div class="kit-hint-panel">
                <div>演示账号（清除演示数据后将自动隐藏）：</div>
                <div>管理员 <code>admin / admin123</code></div>
                <div>销售主管 <code>manager01 / 123456</code></div>
                <div>销售顾问 <code>sales01 / 123456</code></div>
            </div>
        <?php endif; ?>
        <div class="kit-auth-foot">
            <?= e(config('app.name')) ?> · <?= date('Y') ?>
        </div>
    </div>
</div>
<div class="kit-toast-host" aria-live="polite"></div>
<?php clear_old(); ?>
<script src="<?= e(url('ui-kit/js/uikit.js', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/js/uikit.js') ?: 1])) ?>" defer></script>
</body>
</html>
