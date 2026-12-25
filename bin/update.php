#!/usr/bin/env php
<?php
/**
 * 命令行检查与执行在线更新
 *
 * 用法：
 *   php bin/update.php                   # 检查是否有新版本
 *   php bin/update.php --check           # 检查是否有新版本
 *   php bin/update.php --apply           # 下载校验、备份、替换并执行增量升级
 *   php bin/update.php --from=scrm.zip   # 使用本地更新包离线升级
 *   php bin/update.php --no-backup       # 跳过数据库备份（仅调试用）
 *   php bin/update.php --no-upgrade      # 跳过 bin/upgrade.php（仅调试用）
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Support\Updater;

$args = array_slice($argv, 1);
$apply = false;
$fromFile = null;
$runBackup = true;
$runUpgrade = true;
$source = Updater::SOURCE_OFFICIAL;

foreach ($args as $arg) {
    if ($arg === '--check') {
        $apply = false;
    } elseif ($arg === '--apply') {
        $apply = true;
    } elseif (str_starts_with($arg, '--source=')) {
        $source = Updater::normalizeSource(substr($arg, 9));
    } elseif (str_starts_with($arg, '--from=')) {
        $fromFile = trim(substr($arg, 7));
        if ($fromFile === '') {
            fwrite(STDERR, "--from 不能为空\n");
            exit(1);
        }
    } elseif ($arg === '--no-backup') {
        $runBackup = false;
    } elseif ($arg === '--no-upgrade') {
        $runUpgrade = false;
    } else {
        fwrite(STDERR, "未知参数：{$arg}\n");
        exit(1);
    }
}

try {
    if ($fromFile !== null) {
        $path = str_starts_with($fromFile, '/') ? $fromFile : getcwd() . '/' . $fromFile;
        echo "==> 使用本地更新包：{$path}\n";
        $res = Updater::apply($path, null, $runBackup, $runUpgrade);
        echo "==> 更新完成：v{$res['from']} -> v{$res['to']}\n";
        echo "    更新文件：{$res['updated_files']} 个，跳过：{$res['skipped_files']} 个\n";
        echo "    代码回滚包：{$res['rollback_zip']}\n";
        if ($res['backup_output'] !== '') {
            echo "    数据库备份：{$res['backup_output']}\n";
        }
        if ($res['upgrade_output'] !== '') {
            echo $res['upgrade_output'] . "\n";
        }
        exit(0);
    }

    $info = Updater::check(15, $source);
    echo "产品标识：{$info['product']}\n";
    echo "更新来源：" . ($info['source'] === Updater::SOURCE_GITHUB ? 'GitHub Release' : '官方更新中心') . "\n";
    echo "更新地址：{$info['server']}\n";
    echo "当前版本：v{$info['current']}\n";

    if ($info['no_release']) {
        echo "远端状态：暂无已发布版本\n";
        exit(0);
    }

    echo "最新版本：v{$info['latest']}\n";
    if (!$info['has_update']) {
        echo "当前已是最新版本。\n";
        exit(0);
    }

    echo "发布时间：{$info['published_at']}\n";
    echo "包大小：" . round($info['bytes'] / 1024, 1) . " KiB\n";
    echo "SHA-256：{$info['digest']}\n";
    if ($info['notes'] !== '') {
        echo "\n更新说明：\n{$info['notes']}\n\n";
    }

    if (!$apply) {
        echo "执行 php bin/update.php --apply 开始更新。\n";
        exit(0);
    }

    echo "==> 正在下载并校验更新包…\n";
    $zipPath = BASE_PATH . '/storage/updates/scrm-' . $info['latest'] . '.zip';
    try {
        Updater::download($info['download_url'], $zipPath, $info['digest'], max(30, (int) config('updates.timeout', 120)));
        echo "==> SHA-256 校验通过，正在备份并替换文件…\n";
        $res = Updater::apply($zipPath, $info['latest'], $runBackup, $runUpgrade);
    } finally {
        if (is_file($zipPath)) {
            @unlink($zipPath);
        }
    }

    echo "==> 更新完成：v{$res['from']} -> v{$res['to']}\n";
    echo "    更新文件：{$res['updated_files']} 个，跳过：{$res['skipped_files']} 个\n";
    echo "    代码回滚包：{$res['rollback_zip']}\n";
    if ($res['backup_output'] !== '') {
        echo "    数据库备份：{$res['backup_output']}\n";
    }
    if ($res['upgrade_output'] !== '') {
        echo $res['upgrade_output'] . "\n";
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '更新失败：' . $e->getMessage() . "\n");
    exit(1);
}
