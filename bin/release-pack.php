#!/usr/bin/env php
<?php
/**
 * 打包 SCRM 线上更新包（scrm.zip）
 *
 * 用法：
 *   php bin/release-pack.php                      # 输出到 storage/releases/scrm.zip
 *   php bin/release-pack.php --out=dist/scrm.zip  # 指定输出路径
 *   php bin/release-pack.php --verify-only        # 仅校验版本与待打包文件，不写出 zip
 *
 * 打包产物遵循得水小筑更新中心 generic 校验规则：
 *   - 根目录包含 version.json
 *   - 仅收录 Web 运行目录与必要文件（排除 storage/、android/、miniprogram/、tests/、.git/、config.local.php、.env）
 *   - 禁止软链接、反斜杠与路径穿越
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("该脚本仅支持命令行运行\n");
}

$basePath = dirname(__DIR__);
$versionFile = $basePath . '/version.json';
if (!is_file($versionFile)) {
    fwrite(STDERR, "缺少 version.json\n");
    exit(1);
}

$meta = json_decode((string) file_get_contents($versionFile), true);
$version = is_array($meta) && is_string($meta['version'] ?? null) ? trim($meta['version']) : '';
if (!preg_match('/^(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})(?:-[0-9A-Za-z.-]+)?$/D', $version)) {
    fwrite(STDERR, "version.json 中的版本号无效：{$version}\n");
    exit(1);
}

$outPath = $basePath . '/storage/releases/scrm.zip';
$verifyOnly = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--verify-only') {
        $verifyOnly = true;
    } elseif (str_starts_with($arg, '--out=')) {
        $val = trim(substr($arg, 6));
        if ($val === '') {
            fwrite(STDERR, "--out 不能为空\n");
            exit(1);
        }
        $outPath = str_starts_with($val, '/') ? $val : $basePath . '/' . $val;
    } else {
        fwrite(STDERR, "未知参数：{$arg}\n");
        exit(1);
    }
}

$includeDirs = ['bin', 'config', 'data', 'database', 'public', 'routes', 'src', 'views'];
$includeFiles = ['version.json', 'LICENSE', 'README.md'];

$shouldExclude = static function (string $relPath): bool {
    $base = basename($relPath);
    if ($base === '.DS_Store' || str_ends_with($base, '.swp') || str_ends_with($base, '.log')) {
        return true;
    }
    if (preg_match('~(^|/)\.git(/|$)~i', $relPath)) {
        return true;
    }
    if (strcasecmp($base, '.env') === 0 || (str_starts_with(strtolower($base), '.env.') && strcasecmp($base, '.env.example') !== 0)) {
        return true;
    }
    if ($relPath === 'config/config.local.php' || str_starts_with($relPath, 'public/downloads/')) {
        return true;
    }
    if (preg_match('~\.sqlite(?:-(?:wal|shm|journal))?$~i', $relPath)) {
        return true;
    }
    return false;
};

$files = [];
foreach ($includeFiles as $rel) {
    $full = $basePath . '/' . $rel;
    if (is_file($full) && !is_link($full)) {
        $files[$rel] = $full;
    }
}

foreach ($includeDirs as $dir) {
    $absDir = $basePath . '/' . $dir;
    if (!is_dir($absDir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($absDir, FilesystemIterator::SKIP_DOTS)
    );
    /** @var SplFileInfo $info */
    foreach ($it as $info) {
        $full = $info->getPathname();
        $rel = ltrim(str_replace('\\', '/', substr($full, strlen($basePath))), '/');
        if (is_link($full)) {
            fwrite(STDERR, "检测到软链接，已中止打包：{$rel}\n");
            exit(1);
        }
        if (!$info->isFile() || $shouldExclude($rel)) {
            continue;
        }
        if (preg_match('~(^|/)\.\.(/|$)|(^|/)\.(/|$)|^/|//|:~', $rel)) {
            fwrite(STDERR, "检测到非法路径，已中止打包：{$rel}\n");
            exit(1);
        }
        $files[$rel] = $full;
    }
}

ksort($files, SORT_STRING);

foreach (['version.json', 'src/bootstrap.php', 'public/index.php', 'bin/upgrade.php'] as $required) {
    if (!isset($files[$required])) {
        fwrite(STDERR, "缺少关键文件：{$required}\n");
        exit(1);
    }
}

if ($verifyOnly) {
    echo "校验通过：v{$version}，共 " . count($files) . " 个文件\n";
    exit(0);
}

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "缺少 PHP zip 扩展\n");
    exit(1);
}

$outDir = dirname($outPath);
if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
    fwrite(STDERR, "无法创建输出目录：{$outDir}\n");
    exit(1);
}

$tmpZip = $outPath . '.tmp-' . getmypid();
$zip = new ZipArchive();
if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "无法创建 ZIP 文件：{$tmpZip}\n");
    exit(1);
}

$totalBytes = 0;
foreach ($files as $rel => $full) {
    if (!$zip->addFile($full, $rel)) {
        $zip->close();
        @unlink($tmpZip);
        fwrite(STDERR, "写入 ZIP 失败：{$rel}\n");
        exit(1);
    }
    $perms = @fileperms($full);
    if ($perms !== false) {
        $mode = ($perms & 0111) ? 0100755 : 0100644;
        $zip->setExternalAttributesName($rel, ZipArchive::OPSYS_UNIX, $mode << 16);
    }
    $totalBytes += (int) filesize($full);
}

if (!$zip->close() || !rename($tmpZip, $outPath)) {
    @unlink($tmpZip);
    fwrite(STDERR, "保存 ZIP 失败：{$outPath}\n");
    exit(1);
}

$sha256 = (string) hash_file('sha256', $outPath);
$zipSize = (int) filesize($outPath);

echo "打包完成：{$outPath}\n";
echo "版本：v{$version}\n";
echo "文件数：" . count($files) . "（未压缩 " . round($totalBytes / 1024, 1) . " KiB，压缩后 " . round($zipSize / 1024, 1) . " KiB）\n";
echo "SHA-256：{$sha256}\n";
