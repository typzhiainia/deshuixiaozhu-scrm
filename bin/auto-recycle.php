<?php
/**
 * 自动回收超期未跟进客资（建议配置为每日定时任务）
 *
 * crontab 示例（每天凌晨 2 点执行）：
 *   0 2 * * * /usr/bin/php /path/to/crm/bin/auto-recycle.php >> /path/to/crm/storage/recycle.log 2>&1
 *
 * 用法：
 *   php bin/auto-recycle.php          # 使用配置中的天数（默认 15 天）
 *   php bin/auto-recycle.php 30       # 自定义天数
 */

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Support\Database;
use App\Support\Installer;
use App\Services\CustomerService;

if (!Installer::isInstalled()) {
    exit("系统尚未安装，请先运行 php bin/install.php\n");
}

$days = isset($argv[1]) && is_numeric($argv[1]) ? (int) $argv[1] : null;

$start = date('Y-m-d H:i:s');
$done  = CustomerService::autoRecycle($days);

$line = sprintf(
    "[%s] 自动回收完成：共 %d 条（阈值 %d 天）%s",
    $start,
    count($done),
    $days ?? (int) config('business.auto_recycle_days', 15),
    $done ? ' —— ' . implode('、', array_slice($done, 0, 20)) : ''
);

echo $line . PHP_EOL;
@file_put_contents(BASE_PATH . '/storage/recycle.log', $line . PHP_EOL, FILE_APPEND);

// 记录系统操作日志
Database::insert('operation_logs', [
    'user_id'     => null,
    'username'    => 'system',
    'module'      => '定时任务',
    'action'      => '自动回收客资',
    'target_type' => 'customer',
    'target_id'   => null,
    'detail'      => '自动回收客资 ' . count($done) . ' 条',
    'ip'          => null,
    'created_at'  => $start,
]);
