<?php
/**
 * 登录页
 */
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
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
                <svg viewBox="0 0 24 24" fill="currentColor" width="22" height="22"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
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
                <div class="kit-form-group">
                    <label for="username">登录账号</label>
                    <input class="kit-form-control" type="text" id="username" name="username" value="<?= e(old('username')) ?>" autocomplete="username" autofocus required type="text" id="username" name="username" value="<?= e(old('username')) ?>" autocomplete="username" autofocus required>
                </div>
                <div class="kit-form-group">
                    <label for="password">登录密码</label>
                    <input class="kit-form-control" type="password" id="password" name="password" autocomplete="current-password" required type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <div class="kit-full">
                    <button type="submit" class="kit-btn kit-btn-primary kit-btn-block">登 录</button>
                </div>
            </div>
        </form>

        <div class="kit-hint-panel">
            演示账号（安装时勾选演示数据后可用）：<br>
            管理员 <code>admin / admin123</code>；销售主管 <code>manager01 / 123456</code>；销售顾问 <code>sales01 / 123456</code>
        </div>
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
