<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * 在线更新服务：对接得水小筑多产品更新中心（默认 https://data.centos.club，产品标识 scrm）
 *
 * 安全原则：
 *   1. 下载后强制校验 SHA-256 与上游 digest 一致，不匹配直接中止；
 *   2. 解压前校验全部条目（禁止路径穿越、反斜杠、软链接、.git、.env），且必须含 SCRM 关键文件；
 *   3. 永不覆盖 storage/、config/config.local.php 以及已存在的 config/config.php；
 *   4. 覆盖前生成代码回滚包与数据库备份，替换失败自动回滚。
 */
class Updater
{
    public const DEFAULT_SERVER = 'https://data.centos.club';
    public const DEFAULT_PRODUCT = 'scrm';
    public const DEFAULT_GITHUB_REPO = 'typzhiainia/deshuixiaozhu-scrm';
    public const SOURCE_OFFICIAL = 'official';
    public const SOURCE_GITHUB = 'github';
    public const MAX_PACKAGE_BYTES = 268435456; // 256 MiB
    public const MAX_EXTRACTED_BYTES = 1073741824; // 1 GiB
    public const MAX_ENTRIES = 50000;
    public const VERSION_PATTERN = '/^(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})(?:-[0-9A-Za-z.-]+)?$/D';
    public const PRODUCT_PATTERN = '/^[a-z][a-z0-9-]{0,31}$/D';

    private static ?string $versionCache = null;

    public static function currentVersion(): string
    {
        if (self::$versionCache !== null) {
            return self::$versionCache;
        }
        $file = BASE_PATH . '/version.json';
        if (!is_file($file)) {
            return self::$versionCache = '0.0.0';
        }
        $data = json_decode((string) file_get_contents($file), true);
        $ver = is_array($data) && is_string($data['version'] ?? null) ? trim($data['version']) : '';
        return self::$versionCache = (preg_match(self::VERSION_PATTERN, $ver) ? $ver : '0.0.0');
    }

    public static function clearVersionCache(): void
    {
        self::$versionCache = null;
    }

    /**
     * 版本号换算为安卓 versionCode：主*10000 + 次*100 + 修订（如 1.0.1 → 10001）
     */
    public static function versionCode(string $version): int
    {
        $version = ltrim(trim($version), 'vV');
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)/', $version, $m)) {
            return 0;
        }
        return ((int) $m[1]) * 10000 + ((int) $m[2]) * 100 + (int) $m[3];
    }

    private static function isLoopbackHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));
        return $host === 'localhost' || $host === '::1' || str_starts_with($host, '127.');
    }

    public static function serverUrl(): string
    {
        $raw = trim((string) config('updates.server', self::DEFAULT_SERVER));
        $server = rtrim($raw !== '' ? $raw : self::DEFAULT_SERVER, '/');
        $parts = parse_url($server);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['https', 'http'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('更新服务器地址无效，须为不含账号密码的 http/https 链接。');
        }
        if ($scheme !== 'https' && !self::isLoopbackHost((string) $parts['host'])) {
            throw new RuntimeException('更新服务器地址必须使用 HTTPS（本机调试除外）。');
        }
        return $server;
    }

    public static function product(): string
    {
        $product = strtolower(trim((string) config('updates.product', self::DEFAULT_PRODUCT)));
        if (!preg_match(self::PRODUCT_PATTERN, $product)) {
            throw new RuntimeException('更新产品标识无效。');
        }
        return $product;
    }

    public static function normalizeDigest(string $digest): string
    {
        $digest = trim($digest);
        if ($digest === '') {
            return '';
        }
        if (stripos($digest, 'sha256:') === 0) {
            $digest = substr($digest, 7);
        }
        if (!preg_match('/^[a-f0-9]{64}$/iD', $digest)) {
            throw new RuntimeException('更新包 SHA-256 校验值格式无效。');
        }
        return strtolower($digest);
    }

    public static function resolveDownloadUrl(string $server, string $download): string
    {
        $download = trim($download);
        if ($download === '') {
            throw new RuntimeException('更新接口未返回下载地址。');
        }
        $serverParts = parse_url($server);
        $serverScheme = strtolower((string) ($serverParts['scheme'] ?? 'https'));
        $origin = $serverScheme . '://' . ($serverParts['host'] ?? '')
            . (isset($serverParts['port']) ? ':' . $serverParts['port'] : '');

        if (str_starts_with($download, '//')) {
            $url = $serverScheme . ':' . $download;
        } elseif (preg_match('~^https?://~i', $download)) {
            $url = $download;
        } elseif (str_starts_with($download, '/')) {
            $url = $origin . $download;
        } else {
            $url = rtrim($server, '/') . '/' . ltrim($download, '/');
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['https', 'http'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('上游返回的下载地址无效。');
        }
        if ($scheme !== 'https' && !self::isLoopbackHost((string) $parts['host'])) {
            throw new RuntimeException('上游返回的下载地址必须使用 HTTPS。');
        }
        return $url;
    }

    /**
     * 向更新中心检查最新版本
     *
     * @return array{
     *   current: string,
     *   latest: string,
     *   has_update: bool,
     *   no_release: bool,
     *   notes: string,
     *   digest: string,
     *   bytes: int,
     *   published_at: string,
     *   download_url: string,
     *   server: string,
     *   product: string,
     *   checked_at: string
     * }
     */
    public static function normalizeSource(string $source): string
    {
        return strtolower(trim($source)) === self::SOURCE_GITHUB ? self::SOURCE_GITHUB : self::SOURCE_OFFICIAL;
    }

    public static function check(int $timeout = 15, string $source = self::SOURCE_OFFICIAL): array
    {
        if (self::normalizeSource($source) === self::SOURCE_GITHUB) {
            return self::checkGithub($timeout);
        }
        $server = self::serverUrl();
        $product = self::product();
        $current = self::currentVersion();
        $url = $server . '/api/v1/releases/latest?product=' . rawurlencode($product);

        $resp = self::httpGetString($url, $timeout, 1048576);
        if ($resp['status'] === 404) {
            $errData = json_decode($resp['body'], true);
            $errCode = is_array($errData) ? (string) ($errData['error'] ?? '') : '';
            if ($errCode === 'no_release') {
                return [
                    'current'      => $current,
                    'latest'       => '',
                    'has_update'   => false,
                    'no_release'   => true,
                    'notes'        => '',
                    'digest'       => '',
                    'bytes'        => 0,
                    'published_at' => '',
                    'download_url' => '',
                    'server'       => $server,
                    'product'      => $product,
                    'checked_at'   => date('Y-m-d H:i:s'),
                ];
            }
            if ($errCode === 'unknown_product') {
                throw new RuntimeException("更新中心尚未配置产品「{$product}」。");
            }
        }
        if ($resp['status'] !== 200) {
            throw new RuntimeException('检查更新失败：更新中心返回 HTTP ' . $resp['status'] . '。');
        }

        $data = json_decode($resp['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('更新中心返回的 JSON 格式无效。');
        }
        $latest = is_string($data['version'] ?? null) ? trim($data['version']) : '';
        if (!preg_match(self::VERSION_PATTERN, $latest)) {
            throw new RuntimeException('更新中心返回的版本号格式无效。');
        }
        $digest = self::normalizeDigest((string) ($data['digest'] ?? ''));
        if ($digest === '') {
            throw new RuntimeException('更新中心未提供更新包 SHA-256 校验值，已中止。');
        }
        $downloadUrl = self::resolveDownloadUrl($server, (string) ($data['download'] ?? ''));

        return [
            'current'      => $current,
            'latest'       => $latest,
            'has_update'   => version_compare($latest, $current, '>'),
            'no_release'   => false,
            'notes'        => trim((string) ($data['notes'] ?? '')),
            'digest'       => $digest,
            'bytes'        => max(0, (int) ($data['bytes'] ?? 0)),
            'published_at' => trim((string) ($data['published_at'] ?? '')),
            'download_url' => $downloadUrl,
            'server'       => $server,
            'product'      => $product,
            'source'       => self::SOURCE_OFFICIAL,
            'checked_at'   => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * 通过 GitHub Release 检查最新版本
     */
    public static function checkGithub(int $timeout = 15): array
    {
        $repo = trim((string) config('updates.github_repo', self::DEFAULT_GITHUB_REPO));
        if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/D', $repo)) {
            $repo = self::DEFAULT_GITHUB_REPO;
        }
        $current = self::currentVersion();
        $url = 'https://api.github.com/repos/' . $repo . '/releases/latest';

        $resp = self::httpGetString($url, $timeout, 2097152);
        if ($resp['status'] === 404) {
            return [
                'current'      => $current,
                'latest'       => '',
                'has_update'   => false,
                'no_release'   => true,
                'notes'        => '',
                'digest'       => '',
                'bytes'        => 0,
                'published_at' => '',
                'download_url' => '',
                'server'       => 'https://github.com/' . $repo,
                'product'      => self::product(),
                'source'       => self::SOURCE_GITHUB,
                'checked_at'   => date('Y-m-d H:i:s'),
            ];
        }
        if ($resp['status'] !== 200) {
            throw new RuntimeException('检查 GitHub Release 失败：HTTP ' . $resp['status'] . '。');
        }

        $data = json_decode($resp['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('GitHub Release 返回的 JSON 格式无效。');
        }
        $tag = ltrim(trim((string) ($data['tag_name'] ?? '')), 'vV');
        if (!preg_match(self::VERSION_PATTERN, $tag)) {
            throw new RuntimeException('GitHub Release 的版本号格式无效：' . $tag);
        }

        $zipUrl = '';
        $zipBytes = 0;
        $shaUrl = '';
        foreach (($data['assets'] ?? []) as $asset) {
            if (!is_array($asset)) {
                continue;
            }
            $name = (string) ($asset['name'] ?? '');
            if ($name === 'scrm.zip') {
                $zipUrl = (string) ($asset['browser_download_url'] ?? '');
                $zipBytes = max(0, (int) ($asset['size'] ?? 0));
            } elseif ($name === 'scrm.zip.sha256') {
                $shaUrl = (string) ($asset['browser_download_url'] ?? '');
            }
        }
        if ($zipUrl === '' || !preg_match('~^https://~i', $zipUrl)) {
            throw new RuntimeException("GitHub Release v{$tag} 中未找到有效的 scrm.zip 资产文件。");
        }
        if ($shaUrl === '' || !preg_match('~^https://~i', $shaUrl)) {
            throw new RuntimeException("GitHub Release v{$tag} 缺少 scrm.zip.sha256 校验资产，已中止。");
        }

        $shaResp = self::httpGetString($shaUrl, $timeout, 4096);
        if ($shaResp['status'] !== 200 || !preg_match('/([a-fA-F0-9]{64})/', $shaResp['body'], $m)) {
            throw new RuntimeException('无法获取 GitHub Release 的 SHA-256 校验值，已中止。');
        }
        $digest = strtolower($m[1]);

        return [
            'current'      => $current,
            'latest'       => $tag,
            'has_update'   => version_compare($tag, $current, '>'),
            'no_release'   => false,
            'notes'        => trim((string) ($data['body'] ?? '')),
            'digest'       => $digest,
            'bytes'        => $zipBytes,
            'published_at' => trim((string) ($data['published_at'] ?? '')),
            'download_url' => $zipUrl,
            'server'       => 'https://github.com/' . $repo,
            'product'      => self::product(),
            'source'       => self::SOURCE_GITHUB,
            'checked_at'   => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * 下载更新包并校验 SHA-256
     */
    public static function download(string $url, string $destPath, string $expectedDigest = '', int $timeout = 180): string
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('缺少 PHP curl 扩展，无法下载更新包。');
        }
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['https', 'http'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('下载地址无效。');
        }
        $isLoopback = self::isLoopbackHost((string) $parts['host']);
        if ($scheme !== 'https' && !$isLoopback) {
            throw new RuntimeException('下载地址必须使用 HTTPS（本机调试除外）。');
        }

        $expected = self::normalizeDigest($expectedDigest);
        if ($expected === '') {
            throw new RuntimeException('缺少更新包 SHA-256 校验值，已中止下载。');
        }
        $dir = dirname($destPath);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建更新临时目录：' . $dir);
        }

        $tmp = $destPath . '.part-' . getmypid();
        $fp = @fopen($tmp, 'wb');
        if ($fp === false) {
            throw new RuntimeException('无法写入临时下载文件。');
        }

        $written = 0;
        $overflow = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_PROTOCOLS      => $isLoopback ? (CURLPROTO_HTTP | CURLPROTO_HTTPS) : CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => $isLoopback ? (CURLPROTO_HTTP | CURLPROTO_HTTPS) : CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'Deshuixiaozhu-SCRM/' . self::currentVersion(),
            CURLOPT_WRITEFUNCTION  => static function ($handle, string $chunk) use ($fp, &$written, &$overflow): int {
                $len = strlen($chunk);
                if ($written + $len > self::MAX_PACKAGE_BYTES) {
                    $overflow = true;
                    return 0;
                }
                $out = fwrite($fp, $chunk);
                if ($out !== $len) {
                    return 0;
                }
                $written += $out;
                return $out;
            },
        ]);

        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        fclose($fp);

        if ($overflow) {
            @unlink($tmp);
            throw new RuntimeException('更新包超过 256 MiB 限制。');
        }
        if ($ok === false) {
            @unlink($tmp);
            throw new RuntimeException('下载更新包失败：' . ($err !== '' ? $err : '错误码 ' . $errno));
        }
        if ($status !== 200) {
            @unlink($tmp);
            throw new RuntimeException('下载更新包失败：服务器返回 HTTP ' . $status . '。');
        }
        if ($written === 0) {
            @unlink($tmp);
            throw new RuntimeException('下载的更新包为空。');
        }

        $actual = (string) hash_file('sha256', $tmp);
        if (!hash_equals($expected, $actual)) {
            @unlink($tmp);
            throw new RuntimeException('更新包 SHA-256 校验失败，已中止更新。');
        }

        if (!rename($tmp, $destPath)) {
            @unlink($tmp);
            throw new RuntimeException('无法保存下载的更新包。');
        }
        @chmod($destPath, 0600);
        return $actual;
    }

    /**
     * 校验更新包结构与安全性（在写入任何目标文件前执行）
     *
     * @return array{version: string, entries: array<int, array{index: int, name: string, is_exec: bool}>}
     */
    public static function validateZip(string $zipPath, ?string $expectedVersion = null): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('缺少 PHP zip 扩展。');
        }
        if (!is_file($zipPath)) {
            throw new RuntimeException('更新包文件不存在。');
        }
        $size = (int) filesize($zipPath);
        if ($size <= 0 || $size > self::MAX_PACKAGE_BYTES) {
            throw new RuntimeException('更新包大小无效或超过 256 MiB 限制。');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('无法打开更新包 ZIP。');
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('更新包内文件数量过多。');
            }

            $totalSize = 0;
            $entries = [];
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    throw new RuntimeException('更新包条目读取失败。');
                }
                $name = (string) $stat['name'];
                $totalSize += (int) $stat['size'];
                $zip->getExternalAttributesIndex($i, $os, $attrs);
                $isSymlink = (($attrs >> 16) & 0170000) === 0120000;
                $isExec = (($attrs >> 16) & 0111) !== 0;

                if ($totalSize > self::MAX_EXTRACTED_BYTES || $isSymlink || str_contains($name, '\\')) {
                    throw new RuntimeException('更新包包含非法条目（软链接、反斜杠或解压超 1 GiB）。');
                }
                if ($name === '' || preg_match('~(^|/)\.\.(/|$)|(^|/)\.(/|$)|^/|//|:~', $name)
                    || preg_match('~(^|/)\.git(/|$)~i', $name)
                    || preg_match('~(^|/)\.env$~i', $name)) {
                    throw new RuntimeException('更新包包含不安全路径：' . $name);
                }
                if (str_ends_with($name, '/')) {
                    continue;
                }
                $entries[] = [
                    'index'   => $i,
                    'name'    => $name,
                    'is_exec' => $isExec,
                ];
                $names[$name] = true;
            }

            if (!$entries) {
                throw new RuntimeException('更新包不包含任何文件。');
            }
            foreach (['src/bootstrap.php', 'public/index.php'] as $required) {
                if (!isset($names[$required])) {
                    throw new RuntimeException('更新包不是有效的 SCRM 包（缺少 ' . $required . '）。');
                }
            }

            $pkgVersion = '';
            $rawVer = $zip->getFromName('version.json', 8192);
            if (is_string($rawVer)) {
                $meta = json_decode($rawVer, true);
                if (!is_array($meta) || !is_string($meta['version'] ?? null)) {
                    throw new RuntimeException('更新包内 version.json 格式无效。');
                }
                $pkgVersion = trim($meta['version']);
                if (!preg_match(self::VERSION_PATTERN, $pkgVersion)) {
                    throw new RuntimeException('更新包内版本号格式无效：' . $pkgVersion);
                }
            } elseif ($expectedVersion !== null && $expectedVersion !== '') {
                $pkgVersion = $expectedVersion;
            } else {
                throw new RuntimeException('更新包缺少 version.json。');
            }

            if ($expectedVersion !== null && $expectedVersion !== '' && $pkgVersion !== $expectedVersion) {
                throw new RuntimeException("更新包版本（{$pkgVersion}）与预期版本（{$expectedVersion}）不一致。");
            }

            return [
                'version' => $pkgVersion,
                'entries' => $entries,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * 判断更新解压时是否必须跳过该相对路径
     */
    public static function shouldSkipPath(string $relPath, bool $targetExists): bool
    {
        if (preg_match('~^(storage|android|miniprogram|tests|docs|\.git|\.github|\.cnb)(/|$)~i', $relPath)) {
            return true;
        }
        if ($relPath === '.cnb.yml' || $relPath === 'config/config.local.php') {
            return true;
        }
        $base = basename($relPath);
        if (strcasecmp($base, '.env') === 0 || (str_starts_with(strtolower($base), '.env.') && strcasecmp($base, '.env.example') !== 0)) {
            return true;
        }
        // 保护已有现场 config/config.php，避免覆盖数据库账号和 AI 密钥
        if ($relPath === 'config/config.php' && $targetExists) {
            return true;
        }
        return false;
    }

    /**
     * 应用本地更新包：校验 -> 备份 -> 原子替换（失败自动回滚） -> 增量升级脚本
     *
     * @return array{
     *   from: string,
     *   to: string,
     *   updated_files: int,
     *   skipped_files: int,
     *   rollback_zip: string,
     *   backup_output: string,
     *   upgrade_output: string
     * }
     */
    public static function apply(
        string $zipPath,
        ?string $expectedVersion = null,
        bool $runBackup = true,
        bool $runUpgrade = true,
        ?string $targetRoot = null
    ): array {
        $root = rtrim($targetRoot !== null ? $targetRoot : BASE_PATH, '/');
        $isDefaultRoot = realpath($root) !== false && realpath($root) === realpath(BASE_PATH);
        $oldVersion = $isDefaultRoot ? self::currentVersion() : self::readVersionAt($root);

        $validated = self::validateZip($zipPath, $expectedVersion);
        $newVersion = $validated['version'];
        $entries = $validated['entries'];

        $updateDir = $root . '/storage/updates';
        if (!is_dir($updateDir) && !mkdir($updateDir, 0700, true) && !is_dir($updateDir)) {
            throw new RuntimeException('无法创建更新工作目录：' . $updateDir);
        }

        $lockFile = $updateDir . '/update.lock';
        $lock = @fopen($lockFile, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('已有另一个更新任务正在执行，请稍后再试。');
        }

        $backupOutput = '';
        $upgradeOutput = '';
        $rollbackZipPath = $updateDir . '/rollback-' . $oldVersion . '-' . date('Ymd-His') . '.zip';
        $overwritten = [];
        $added = [];
        $updatedCount = 0;
        $skippedCount = 0;

        try {
            if ($runBackup && $isDefaultRoot && Installer::isInstalled() && is_file($root . '/bin/backup.php')) {
                $backupOutput = self::runCliScript($root . '/bin/backup.php');
            }

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('无法打开更新包 ZIP。');
            }

            $rollback = new ZipArchive();
            if ($rollback->open($rollbackZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                $zip->close();
                throw new RuntimeException('无法创建代码回滚包：' . $rollbackZipPath);
            }

            try {
                // 先记录将被覆盖的旧文件到回滚包
                foreach ($entries as $entry) {
                    $rel = $entry['name'];
                    $dest = $root . '/' . $rel;
                    $exists = is_file($dest);
                    if (self::shouldSkipPath($rel, $exists)) {
                        continue;
                    }
                    if ($exists) {
                        $rollback->addFile($dest, $rel);
                    }
                }
                if (!$rollback->close()) {
                    throw new RuntimeException('保存代码回滚包失败。');
                }
                @chmod($rollbackZipPath, 0600);

                // 执行原子替换
                foreach ($entries as $entry) {
                    $rel = $entry['name'];
                    $dest = $root . '/' . $rel;
                    $exists = is_file($dest);
                    if (self::shouldSkipPath($rel, $exists)) {
                        $skippedCount++;
                        continue;
                    }
                    if (is_link($dest)) {
                        throw new RuntimeException('目标路径是软链接，已中止覆盖：' . $rel);
                    }

                    $parent = dirname($dest);
                    if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                        throw new RuntimeException('无法创建目录：' . $parent);
                    }

                    $stream = $zip->getStream($rel);
                    if ($stream === false) {
                        throw new RuntimeException('无法读取包内文件：' . $rel);
                    }
                    $tmpFile = $parent . '/.upd-' . bin2hex(random_bytes(6));
                    $out = @fopen($tmpFile, 'wb');
                    if ($out === false) {
                        fclose($stream);
                        throw new RuntimeException('无法写入目标目录：' . $parent);
                    }
                    $copied = stream_copy_to_stream($stream, $out);
                    fclose($stream);
                    fclose($out);
                    if ($copied === false) {
                        @unlink($tmpFile);
                        throw new RuntimeException('写出文件失败：' . $rel);
                    }

                    @chmod($tmpFile, $entry['is_exec'] ? 0755 : 0644);
                    if (!rename($tmpFile, $dest)) {
                        @unlink($tmpFile);
                        throw new RuntimeException('替换文件失败：' . $rel);
                    }

                    if ($exists) {
                        $overwritten[] = $rel;
                    } else {
                        $added[] = $rel;
                    }
                    $updatedCount++;
                }

                // 若压缩包不含 version.json（兼容旧自定义包），写入更新后的版本号
                $hasVerFile = is_file($root . '/version.json') && self::readVersionAt($root) === $newVersion;
                if (!$hasVerFile) {
                    $verTmp = $root . '/.ver-' . bin2hex(random_bytes(4));
                    file_put_contents($verTmp, json_encode(['version' => $newVersion], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
                    @chmod($verTmp, 0644);
                    rename($verTmp, $root . '/version.json');
                }
            } catch (\Throwable $e) {
                $zip->close();
                self::rollback($root, $rollbackZipPath, $overwritten, $added);
                throw $e;
            }
            $zip->close();

            if ($isDefaultRoot) {
                self::clearVersionCache();
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
            }

            if ($runUpgrade && $isDefaultRoot && Installer::isInstalled() && is_file($root . '/bin/upgrade.php')) {
                try {
                    $upgradeOutput = self::runCliScript($root . '/bin/upgrade.php');
                } catch (\Throwable $e) {
                    // 代码已替换但升级脚本失败：回滚代码，避免现场留下新旧混杂的文件
                    self::rollback($root, $rollbackZipPath, $overwritten, $added);
                    throw new RuntimeException('升级脚本执行失败，代码已回滚：' . $e->getMessage());
                }
            }

            // 仅保留最近 5 份回滚包
            $rollbacks = glob($updateDir . '/rollback-*.zip') ?: [];
            rsort($rollbacks);
            foreach (array_slice($rollbacks, 5) as $oldRb) {
                @unlink($oldRb);
            }

            if ($isDefaultRoot && (bool) config('updates.telemetry', false)) {
                self::reportTelemetry($newVersion);
            }

            return [
                'from'           => $oldVersion,
                'to'             => $newVersion,
                'updated_files'  => $updatedCount,
                'skipped_files'  => $skippedCount,
                'rollback_zip'   => $rollbackZipPath,
                'backup_output'  => $backupOutput,
                'upgrade_output' => $upgradeOutput,
            ];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * 一站式远程更新：检查 -> 下载校验 -> 备份与替换 -> 升级脚本
     */
    public static function upgradeFromRemote(string $source = self::SOURCE_OFFICIAL): array
    {
        $info = self::check(15, $source);
        if (!$info['has_update']) {
            throw new RuntimeException($info['no_release']
                ? '更新中心暂无可用发布版本。'
                : "当前已是最新版本（v{$info['current']}）。");
        }
        $timeout = max(30, (int) config('updates.timeout', 120));
        $zipPath = BASE_PATH . '/storage/updates/scrm-' . $info['latest'] . '.zip';
        try {
            self::download($info['download_url'], $zipPath, $info['digest'], $timeout);
            return self::apply($zipPath, $info['latest'], true, true);
        } finally {
            if (is_file($zipPath)) {
                @unlink($zipPath);
            }
        }
    }

    /**
     * 可选的安装统计上报（默认关闭，需 config updates.telemetry=true）
     */
    public static function reportTelemetry(string $version, ?string $serverOverride = null): bool
    {
        if (!extension_loaded('curl') || !preg_match(self::VERSION_PATTERN, $version)) {
            return false;
        }
        try {
            $server = $serverOverride !== null ? rtrim($serverOverride, '/') : self::serverUrl();
            $product = self::product();
            $secret = Setting::get('update_install_id');
            if ($secret === null || $secret === '') {
                $secret = bin2hex(random_bytes(32));
                Setting::set('update_install_id', $secret);
            }
            $payload = json_encode([
                'product' => $product,
                'id'      => hash('sha256', $secret),
                'version' => $version,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            $ch = curl_init($server . '/report.php');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT      => 'Deshuixiaozhu-SCRM/' . $version,
            ]);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return $status === 204;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param array<int, string> $overwritten
     * @param array<int, string> $added
     */
    private static function rollback(string $root, string $rollbackZipPath, array $overwritten, array $added): void
    {
        if ($overwritten && is_file($rollbackZipPath)) {
            $rb = new ZipArchive();
            if ($rb->open($rollbackZipPath, ZipArchive::RDONLY) === true) {
                foreach ($overwritten as $rel) {
                    $content = $rb->getFromName($rel);
                    if (is_string($content)) {
                        @file_put_contents($root . '/' . $rel, $content);
                    }
                }
                $rb->close();
            }
        }
        foreach ($added as $rel) {
            @unlink($root . '/' . $rel);
        }
    }

    private static function readVersionAt(string $root): string
    {
        $file = $root . '/version.json';
        if (!is_file($file)) {
            return '0.0.0';
        }
        $data = json_decode((string) file_get_contents($file), true);
        $ver = is_array($data) && is_string($data['version'] ?? null) ? trim($data['version']) : '';
        return preg_match(self::VERSION_PATTERN, $ver) ? $ver : '0.0.0';
    }

    private static function runCliScript(string $script): string
    {
        $php = self::phpCliBinary();
        $cmd = [$php, $script];
        $proc = @proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, BASE_PATH);
        if (!is_resource($proc)) {
            throw new RuntimeException('无法启动脚本：' . basename($script));
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            throw new RuntimeException(basename($script) . ' 执行失败：' . trim($stderr !== '' ? $stderr : $stdout));
        }
        return trim($stdout);
    }

    private static function phpCliBinary(): string
    {
        if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && is_executable(PHP_BINARY)) {
            return PHP_BINARY;
        }
        $candidate = PHP_BINDIR . '/php';
        if (is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
        return 'php';
    }

    /**
     * @return array{status: int, body: string}
     */
    private static function httpGetString(string $url, int $timeout, int $maxBytes): array
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('缺少 PHP curl 扩展，无法连接更新中心。');
        }
        $body = '';
        $overflow = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT  => 10,
            CURLOPT_TIMEOUT         => $timeout,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 3,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
            CURLOPT_USERAGENT       => 'Deshuixiaozhu-SCRM/' . self::currentVersion(),
            CURLOPT_WRITEFUNCTION   => static function ($handle, string $chunk) use (&$body, &$overflow, $maxBytes): int {
                $len = strlen($chunk);
                if (strlen($body) + $len > $maxBytes) {
                    $overflow = true;
                    return 0;
                }
                $body .= $chunk;
                return $len;
            },
        ]);

        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($overflow) {
            throw new RuntimeException('更新中心响应体积超出限制。');
        }
        if ($ok === false) {
            throw new RuntimeException('连接更新中心失败：' . ($err !== '' ? $err : '错误码 ' . $errno));
        }
        return ['status' => $status, 'body' => $body];
    }
}
