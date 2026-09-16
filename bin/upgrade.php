<?php
/**
 * 增量升级脚本
 *
 * 用法：
 *   php bin/upgrade.php            # 补齐表结构，并回填缺失的号码归属地
 *   php bin/upgrade.php --force    # 忽略已有值，按最新号段库全量重算归属地
 *   php bin/upgrade.php --dry-run  # 只统计待处理数量，不写库
 *
 * 说明：表结构的「加列」是幂等的，可以重复执行；本脚本负责的是历史数据的回填。
 * 回填依据号段库（data/phone_area.dat），更新号段库后可用 --force 重算。
 */

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Support\Database;
use App\Support\Installer;
use App\Support\PhoneArea;
use App\Support\Schema;

if (!Installer::isInstalled()) {
    exit("系统尚未安装，请先执行：php bin/install.php\n");
}

$dryRun  = in_array('--dry-run', $argv, true);
$force   = in_array('--force', $argv, true);
$batch   = 500;

echo "==> 检查表结构…\n";
Schema::ensureCustomerArea();
if (!Schema::hasColumn('customers', 'phone_province')) {
    exit("    失败：customers.phone_province 列不存在，请检查数据库账号是否有 ALTER 权限。\n");
}
echo "    customers.phone_province / phone_city 就绪\n";
echo "    号段库：" . (PhoneArea::available() ? '已加载' : '缺失（请执行 php bin/build-phone-data.php）') . "\n";

// 待处理：有手机号但归属地为空；--force 时连已有值一起重算
if ($force) {
    $where = "phone IS NOT NULL AND phone <> ''";
} else {
    $where = "phone IS NOT NULL AND phone <> '' AND (phone_province IS NULL OR phone_province = '')";
}

$pending = (int) Database::value('SELECT COUNT(*) FROM customers WHERE ' . $where, [], 0);
echo "==> 待回填客资：{$pending} 条" . ($force ? '（--force 全量重算）' : '') . "\n";

if ($dryRun) {
    $stale = (int) Database::value(
        "SELECT COUNT(*) FROM customers WHERE (phone IS NULL OR phone = '') AND phone_province IS NOT NULL",
        [],
        0
    );
    echo "    另有 {$stale} 条已清空手机号但残留归属地的记录待清理\n";
    echo "    已跳过写入（--dry-run）\n";
    exit(0);
}

$updated = 0;
$unknown = 0;
$lastId  = 0;

while (true) {
    $rows = Database::all(
        'SELECT id, phone FROM customers WHERE ' . $where . ' AND id > ? ORDER BY id LIMIT ' . $batch,
        [$lastId]
    );
    if (!$rows) {
        break;
    }

    Database::transaction(function () use ($rows, &$updated, &$unknown) {
        foreach ($rows as $row) {
            $area = PhoneArea::lookup((string) $row['phone']);
            if ($area === null || empty($area['province'])) {
                $unknown++;
                continue;
            }
            Database::update(
                'customers',
                ['phone_province' => $area['province'], 'phone_city' => $area['city']],
                'id = ?',
                [(int) $row['id']]
            );
            $updated++;
        }
    });

    $lastId = (int) end($rows)['id'];
    echo '.';
    if ($updated % 5000 < $batch) {
        echo ' ' . number_format($updated) . "\n";
    }
}
echo "\n";

// 手机号被清空后归属地残留的记录，一并清理
$cleared = Database::run(
    "UPDATE customers SET phone_province = NULL, phone_city = NULL
     WHERE (phone IS NULL OR phone = '') AND phone_province IS NOT NULL"
)->rowCount();

echo "==> 回填完成：{$updated} 条已写入归属地，{$unknown} 条无法识别（非手机号或号段库未收录）\n";
if ($cleared > 0) {
    echo "    清理了 {$cleared} 条手机号为空但残留归属地的记录\n";
}
