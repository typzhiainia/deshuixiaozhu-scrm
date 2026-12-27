<?php
/**
 * 主布局
 *
 * @var string $content
 * @var array|null $authUser
 * @var string $title
 * @var array{poolCount?: int, reminderCount?: int} $sidebarBadges
 * @var array<int, string> $extraScripts
 */

use App\Support\Acl;

$user  = $authUser;
$title = $title ?? config('app.name');
$path  = $currentPath ?? '/';

$poolCount     = (int) ($sidebarBadges['poolCount'] ?? 0);
$reminderCount = (int) ($sidebarBadges['reminderCount'] ?? 0);

$icons = [
    'dashboard'  => 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z',
    'customers'  => 'M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z',
    'pool'       => 'M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H5v-3h3.56c.69 1.19 1.97 2 3.45 2s2.75-.81 3.45-2H19v3zm0-5h-4.99c0 1.1-.9 2-2 2s-2-.9-2-2H5V5h14v9z',
    'followups'  => 'M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z',
    'recordings' => 'M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm5.91-3c-.49 0-.9.36-.98.85C16.52 14.2 14.47 16 12 16s-4.52-1.8-4.93-4.15c-.08-.49-.49-.85-.98-.85-.61 0-1.09.54-1 1.14.49 3 2.89 5.35 5.91 5.78V20c0 .55.45 1 1 1s1-.45 1-1v-2.08c3.02-.43 5.42-2.78 5.91-5.78.1-.6-.39-1.14-1-1.14z',
    'reports'    => 'M5 9.2h3V19H5zM10.6 5h2.8v14h-2.8zm5.6 8H19v6h-2.8z',
    'products'   => 'M20 6h-2.18c.11-.31.18-.65.18-1a3 3 0 0 0-3-3c-1.05 0-1.96.54-2.5 1.35L12 4.1l-.5-.75A2.996 2.996 0 0 0 9 2a3 3 0 0 0-3 3c0 .35.07.69.18 1H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2zM4 19V8h16v11H4z',
    'contracts'  => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z',
    'users'      => 'M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z',
    'roles'      => 'M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z',
    'logs'       => 'M13 3c-4.97 0-9 4.03-9 9H1l3.89 3.89.07.14L9 12H6c0-3.87 3.13-7 7-7s7 3.13 7 7-3.13 7-7 7c-1.93 0-3.68-.79-4.94-2.06l-1.42 1.42C8.27 19.99 10.51 21 13 21c4.97 0 9-4.03 9-9s-4.03-9-9-9zm-1 5v5l4.28 2.54.72-1.21-3.5-2.08V8H12z',
    'profile'    => 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 3c1.66 0 3 1.34 3 3s-1.34 3-3 3-3-1.34-3-3 1.34-3 3-3zm0 14.2c-2.5 0-4.71-1.28-6-3.22.03-1.99 4-3.08 6-3.08 1.99 0 5.97 1.09 6 3.08-1.29 1.94-3.5 3.22-6 3.22z',
    'reminders'  => 'M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z',
    'settings'   => 'M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.488.488 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6A3.6 3.6 0 1 1 12 8.4a3.6 3.6 0 0 1 0 7.2z',
];

$navGroups = [
    '业务中心' => [
        ['label' => '工作台', 'path' => '/', 'icon' => 'dashboard', 'show' => true],
        ['label' => '客资管理', 'path' => '/customers', 'icon' => 'customers', 'show' => Acl::can('customer.view')],
        ['label' => '公海池', 'path' => '/pool', 'icon' => 'pool', 'show' => Acl::canViewPool(), 'badge' => $poolCount ?: null],
        ['label' => '跟进记录', 'path' => '/followups', 'icon' => 'followups', 'show' => Acl::can('followup.view')],
        ['label' => '通话录音', 'path' => '/recordings', 'icon' => 'recordings', 'show' => Acl::can('recording.view')],
        ['label' => '产品管理', 'path' => '/products', 'icon' => 'products', 'show' => Acl::can('product.view')],
        ['label' => '合同管理', 'path' => '/contracts', 'icon' => 'contracts', 'show' => Acl::can('contract.view')],
        ['label' => '跟进提醒', 'path' => '/reminders', 'icon' => 'reminders', 'show' => Acl::can('customer.view'), 'badge' => $reminderCount ?: null],
        ['label' => '统计报表', 'path' => '/reports', 'icon' => 'reports', 'show' => Acl::can('report.view')],
    ],
    '系统管理' => [
        ['label' => '员工管理', 'path' => '/users', 'icon' => 'users', 'show' => Acl::can('user.manage')],
        ['label' => '角色权限', 'path' => '/roles', 'icon' => 'roles', 'show' => Acl::can('role.manage')],
        ['label' => '自定义字段', 'path' => '/custom-fields', 'icon' => 'settings', 'show' => Acl::can('system.setting')],
        ['label' => '系统参数', 'path' => '/settings', 'icon' => 'settings', 'show' => Acl::can('system.setting')],
        ['label' => '操作日志', 'path' => '/logs', 'icon' => 'logs', 'show' => Acl::can('log.view')],
        ['label' => '登录日志', 'path' => '/logs/logins', 'icon' => 'logs', 'show' => Acl::can('log.view')],
    ],
    '个人' => [
        ['label' => '个人中心', 'path' => '/profile', 'icon' => 'profile', 'show' => true],
    ],
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="<?= e(url("favicon.svg")) ?>" type="image/svg+xml">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="login-url" content="<?= e(url('/login')) ?>">
    <title><?= e($title) ?> · <?= e(config('app.name')) ?></title>
    <link rel="stylesheet" href="<?= e(url('ui-kit/css/tokens.css', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/css/tokens.css') ?: 1])) ?>">
    <link rel="stylesheet" href="<?= e(url('ui-kit/css/uikit.css', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/css/uikit.css') ?: 1])) ?>">
</head>
<body>
<div class="kit-app">
    <aside class="kit-app-sidebar">
        <div class="kit-brand">
            <span class="kit-logo">
                <svg viewBox="0 0 32 32" fill="currentColor" width="20" height="20"><path d="M16 4c4.5 5.6 8 9.6 8 13.6a8 8 0 0 1-16 0C8 13.6 11.5 9.6 16 4z"/></svg>
            </span>
            <span class="kit-brand-text"><?= e(config('app.name')) ?></span>
        </div>

        <?php foreach ($navGroups as $groupName => $items): ?>
            <?php $visible = array_filter($items, static fn($i) => !empty($i['show'])); ?>
            <?php if (!$visible) { continue; } ?>
            <div class="kit-nav-group"><?= e($groupName) ?></div>
            <?php foreach ($visible as $item): ?>
                <a class="kit-nav-item <?= nav_active($item['path'], $path) ?>" href="<?= e(url($item['path'])) ?>">
                    <svg class="kit-icon" viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="<?= e($icons[$item['icon']] ?? $icons['dashboard']) ?>"/></svg>
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['badge'])): ?>
                        <span class="kit-nav-badge"><?= (int) $item['badge'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <div class="kit-sidebar-foot">
            <?= e(config('app.short', 'CRM')) ?> v<?= e(\App\Support\Updater::currentVersion()) ?> · <?= e(config('database.driver') === 'mysql' ? 'MySQL' : 'SQLite') ?>
        </div>
    </aside>

    <div class="kit-app-main">
        <header class="kit-app-topbar">
            <div class="kit-page-title"><?= e($title) ?></div>
            <span class="kit-scope-tag">数据范围：<?= e(Acl::scopeLabel()) ?></span>
            <div class="kit-spacer"></div>
            <?php if ($user): ?>
                <div class="kit-user-chip">
                    <span class="kit-avatar"><?= e(mb_substr((string) $user['real_name'], 0, 1, 'UTF-8')) ?></span>
                    <span class="kit-user-chip-text">
                        <?= e($user['real_name']) ?>
                        <?php if (!empty($user['role_name']) && $user['role_name'] !== $user['real_name']): ?>
                            <span class="kit-text-muted">· <?= e($user['role_name']) ?></span>
                        <?php endif; ?>
                    </span>
                </div>
                <form method="post" action="<?= e(url('/logout')) ?>" class="kit-m-0" data-ajax="redirect">
                    <?= csrf_field() ?>
                    <button type="submit" class="kit-btn kit-btn-sm kit-btn-outline" formaction="<?= e(url('/logout')) ?>" formmethod="post">退出</button>
                </form>
            <?php endif; ?>
        </header>

        <main class="kit-app-content">
            <?php $flashes = take_flashes(); ?>
            <?php foreach ($flashes as $f): ?>
                <?php $tone = $f['type'] === 'error' ? 'error' : ($f['type'] === 'info' ? 'info' : ($f['type'] === 'warning' ? 'warning' : 'success')); ?>
                <div class="kit-alert kit-alert-<?= e($tone) ?>" data-flash-alert="<?= e($tone) ?>">
                    <span><?= e($f['message']) ?></span>
                </div>
            <?php endforeach; ?>

            <?= $content ?>
        </main>
    </div>
</div>
<?php clear_old(); ?>
<div class="kit-toast-host" aria-live="polite"></div>
<script src="<?= e(url('ui-kit/js/uikit.js', ['v' => @filemtime(BASE_PATH . '/public/ui-kit/js/uikit.js') ?: 1])) ?>" defer></script>
<?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
    <?php foreach ($extraScripts as $scriptPath): ?>
        <script src="<?= e(url($scriptPath, ['v' => @filemtime(BASE_PATH . '/public/' . ltrim($scriptPath, '/')) ?: 1])) ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
