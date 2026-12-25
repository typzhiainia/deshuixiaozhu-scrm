<?php
/**
 * 数据库备份（建议配置为每日定时任务）
 *
 * crontab 示例（每天凌晨 3 点备份，保留最近 14 份）：
 *   0 3 * * * /usr/bin/php /path/to/crm/bin/backup.php >> /path/to/crm/storage/backup.log 2>&1
 *
 * 用法：
 *   php bin/backup.php            # 备份到 storage/backups，保留 14 份
 *   php bin/backup.php 30         # 保留最近 30 份
 *   php bin/backup.php 14 /data/b # 指定备份目录
 *
 * SQLite 使用 VACUUM INTO 生成一致性快照（运行中也安全）；MySQL 调用 mysqldump。
 * 备份文件包含全部客户数据，请妥善保管，目录已默认禁止 Web 访问（位于 public 之外）。
 */

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Support\Database;
use App\Support\Installer;

if (!Installer::isInstalled()) {
    exit("系统尚未安装，请先运行 php bin/install.php\n");
}

$keep = isset($argv[1]) && ctype_digit($argv[1]) && (int) $argv[1] > 0 ? (int) $argv[1] : 14;
$dir  = rtrim($argv[2] ?? (BASE_PATH . '/storage/backups'), '/');
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "无法创建备份目录：$dir\n");
    exit(1);
}

$driver = config('database.driver');
$stamp  = date('Ymd-His');

if ($driver === 'mysql') {
    $c    = config('database.mysql');
    $file = "$dir/crm-$stamp.sql.gz";
    $cmd  = ['mysqldump', '--single-transaction', '--default-character-set=utf8mb4',
        '-h', (string) $c['host'], '-P', (string) $c['port'], '-u', (string) $c['username'], (string) $c['database']];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['MYSQL_PWD' => (string) $c['password'], 'PATH' => getenv('PATH')]);
    if (!is_resource($proc)) {
        fwrite(STDERR, "无法执行 mysqldump，请确认已安装\n");
        exit(1);
    }
    $gz = gzopen($file, 'wb9');
    while (!feof($pipes[1])) {
        gzwrite($gz, (string) fread($pipes[1], 65536));
    }
    gzclose($gz);
    $err  = stream_get_contents($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0) {
        @unlink($file);
        fwrite(STDERR, "mysqldump 失败：$err\n");
        exit(1);
    }
} else {
    $tmp = "$dir/crm-$stamp.sqlite";
    Database::pdo()->exec("VACUUM INTO '" . str_replace("'", "''", $tmp) . "'");
    $file = $tmp . '.gz';
    $in   = fopen($tmp, 'rb');
    $gz   = gzopen($file, 'wb9');
    while (!feof($in)) {
        gzwrite($gz, (string) fread($in, 65536));
    }
    fclose($in);
    gzclose($gz);
    unlink($tmp);
}
@chmod($file, 0600);

// 只清理本脚本生成的文件，保留最近 $keep 份
$all = glob("$dir/crm-*.gz") ?: [];
rsort($all);
foreach (array_slice($all, $keep) as $old) {
    @unlink($old);
}

echo '[' . date('Y-m-d H:i:s') . '] 备份完成：' . basename($file) . ' (' . round(filesize($file) / 1024, 1) . " KB)，当前保留 " . min(count($all), $keep) . " 份\n";
