<?php
/**
 * 定时主动拉取已启用广告平台的线索（巨量引擎 / 巨量本地推 / 腾讯广告）
 *
 * crontab 示例（每 10 分钟执行一次）：
 *   0,10,20,30,40,50 * * * * /usr/bin/php /path/to/scrm/bin/sync-ad-leads.php >> /path/to/scrm/storage/ad-sync.log 2>&1
 *
 * 用法：
 *   php bin/sync-ad-leads.php        # 默认拉取最近 24 小时
 *   php bin/sync-ad-leads.php 72     # 拉取最近 72 小时
 */

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Services\AdPlatformService;
use App\Support\Installer;

if (!Installer::isInstalled()) {
    exit("系统尚未安装，请先运行 php bin/install.php\n");
}

$hours = isset($argv[1]) && is_numeric($argv[1]) ? max(1, (int) $argv[1]) : 24;
$endTime = date('Y-m-d H:i:s');
$startTime = date('Y-m-d H:i:s', time() - $hours * 3600);

$targets = ['oceanengine', 'douyin_local', 'tencent'];
$totalNew = 0;
$totalDup = 0;

foreach ($targets as $code) {
    $cfg = AdPlatformService::config($code);
    if (!$cfg['enabled'] || $cfg['access_token'] === '') {
        continue;
    }

    // 接近过期时自动尝试刷新 Token
    if ($cfg['refresh_token'] !== '' && $cfg['token_expires_at'] > 0 && $cfg['token_expires_at'] - time() < 1800) {
        $ref = AdPlatformService::refreshAccessToken($code);
        echo '[' . date('Y-m-d H:i:s') . "] {$code} 刷新 Token：" . ($ref['ok'] ? '成功' : ('失败 - ' . ($ref['message'] ?? ''))) . "\n";
    }

    $res = AdPlatformService::pullLeads($code, $startTime, $endTime, 1, 50);
    if (!$res['ok']) {
        echo '[' . date('Y-m-d H:i:s') . "] {$code} 拉取失败：" . ($res['message'] ?? '未知错误') . "\n";
        continue;
    }
    $totalNew += (int) ($res['imported'] ?? 0);
    $totalDup += (int) ($res['duplicate'] ?? 0);
    echo '[' . date('Y-m-d H:i:s') . "] {$code} 拉取完成：新增 {$res['imported']}，重复 {$res['duplicate']}，失败 {$res['failed']}\n";
}

echo '[' . date('Y-m-d H:i:s') . "] 全部完成：合计新增 {$totalNew}，重复 {$totalDup}\n";
