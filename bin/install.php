<?php
/**
 * 命令行安装脚本
 *
 * 用法：
 *   php bin/install.php                          # 默认 admin/admin123，含演示数据
 *   php bin/install.php admin 你的密码 --no-demo  # 自定义账号密码，不含演示数据
 */

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Support\Installer;

$args     = array_slice($argv, 1);
$noDemo   = in_array('--no-demo', $args, true);
$args     = array_values(array_filter($args, static function ($v) {
    return strpos($v, '--') !== 0;
}));

$username = $args[0] ?? 'admin';
$password = $args[1] ?? 'admin123';

if (Installer::isInstalled()) {
    echo "系统已安装。\n";
    $path = (string) config('database.sqlite.path');
    echo "如需重新安装，请先删除数据文件：" . $path . "\n";
    exit(1);
}

$logs = Installer::install([
    'admin_username' => $username,
    'admin_password' => $password,
    'admin_name'     => '系统管理员',
    'demo'           => !$noDemo,
]);

foreach ($logs as $line) {
    echo $line . "\n";
}

echo "\n安装完成！\n";
echo "管理员账号：" . $username . " / " . $password . "\n";
echo "启动开发服务器：php -S 0.0.0.0:8000 -t public public/router.php\n";
