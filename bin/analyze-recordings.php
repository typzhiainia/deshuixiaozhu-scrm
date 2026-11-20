<?php
/**
 * 批量处理待分析的通话录音
 *
 * 用法：
 *   php bin/analyze-recordings.php            # 处理 pending / failed 且已有转写文本的录音
 *   php bin/analyze-recordings.php --limit=20 # 每次最多处理 N 条
 *
 * 说明：
 *   LLM 未配置时，录音会保持在 pending 状态；
 *   配置好 config/config.php 的 recordings.ai.llm 后再执行即可。
 */

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Models\CallRecording;
use App\Services\RecordingService;
use App\Support\Database;
use App\Support\Installer;

if (!Installer::isInstalled()) {
    exit("系统尚未安装，请先执行：php bin/install.php\n");
}

$limit = 50;
foreach ($argv as $arg) {
    if (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = max(1, (int) $m[1]);
    }
}

$rows = Database::all(
    "SELECT id FROM call_recordings
     WHERE transcript IS NOT NULL AND transcript <> ''
       AND status IN ('pending', 'failed')
     ORDER BY id ASC
     LIMIT " . $limit
);

if (!$rows) {
    echo "没有待分析的录音\n";
    exit(0);
}

$done = 0;
$failed = 0;
foreach ($rows as $row) {
    try {
        RecordingService::process((int) $row['id']);
        $done++;
        echo "✔ 录音 #{$row['id']} 分析完成\n";
    } catch (\Throwable $e) {
        $failed++;
        echo "✖ 录音 #{$row['id']} 分析失败：{$e->getMessage()}\n";
    }
}

echo "处理完成：成功 {$done} 条，失败 {$failed} 条\n";
