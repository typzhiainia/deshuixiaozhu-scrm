<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Setting;
use App\Support\Updater;

/**
 * 系统参数与在线更新：管理员可调整的业务规则及版本升级
 */
class SettingController extends Controller
{
    public function index(): void
    {
        Acl::authorize('system.setting');

        $updateInfo = $_SESSION['__update_check'] ?? null;
        if (!is_array($updateInfo)) {
            $updateInfo = null;
        }
        $server = rtrim((string) config('updates.server', Updater::DEFAULT_SERVER), '/');
        $product = (string) config('updates.product', Updater::DEFAULT_PRODUCT);

        $this->view('settings/index', [
            'title'          => '系统参数',
            'currentVersion' => Updater::currentVersion(),
            'updateServer'   => $server,
            'updateProduct'  => $product,
            'updateInfo'     => $updateInfo,
            'adPlatforms'    => \App\Services\AdPlatformService::overview(),
        ]);
    }

    public function save(): void
    {
        Acl::authorize('system.setting');

        $values = [];
        $errors = [];
        foreach (Setting::EDITABLE as $key => [$min, $max]) {
            if (!array_key_exists($key, $_POST)) {
                continue;
            }
            $value = (int) input($key, 0);
            if ($value < $min || $value > $max) {
                $errors[$key] = "取值需在 {$min} - {$max} 之间";
            }
            $values[$key] = $value;
        }

        if ($errors) {
            $this->redirectWithErrors('/settings', $errors, $_POST);
        }

        foreach ($values as $key => $value) {
            Setting::set($key, (string) $value, (int) Auth::id());
        }
        foreach (Setting::TEXT_KEYS as $key) {
            if (array_key_exists($key, $_POST)) {
                Setting::set($key, trim((string) $_POST[$key]), (int) Auth::id());
            }
        }
        Setting::applyToConfig();

        ActivityLog::operation(
            '系统管理',
            '系统参数设置',
            '更新系统参数（公海/脱敏/质检词/自动分配/Webhook/群通知）'
        );

        flash('success', '系统参数已保存，立即生效');
        redirect('/settings');
    }

    public function saveAdPlatforms(): void
    {
        Acl::authorize('system.setting');
        $uid = (int) Auth::id();
        $secretFields = ['app_secret', 'access_token', 'refresh_token', 'aes_key', 'callback_secret'];
        foreach (array_keys(\App\Services\AdPlatformService::PLATFORMS) as $code) {
            $enabled = !empty($_POST["ad_{$code}_enabled"]) ? '1' : '0';
            Setting::set("ad_{$code}_enabled", $enabled, $uid);
            foreach (['app_id', 'advertiser_id'] as $plainField) {
                $key = "ad_{$code}_{$plainField}";
                if (array_key_exists($key, $_POST)) {
                    Setting::set($key, trim((string) $_POST[$key]), $uid);
                }
            }
            foreach ($secretFields as $field) {
                $key = "ad_{$code}_{$field}";
                if (!array_key_exists($key, $_POST)) {
                    continue;
                }
                $val = trim((string) $_POST[$key]);
                // 密钥类留空表示保持原值不变，避免误清空或回显明文
                if ($val !== '') {
                    Setting::set($key, $val, $uid);
                }
            }
        }
        Setting::applyToConfig();
        ActivityLog::operation('系统管理', '广告平台配置', '更新广告平台接入配置');
        flash('success', '广告平台接入配置已保存，回调接口立即生效');
        redirect('/settings');
    }

    public function checkUpdate(): void
    {
        Acl::authorize('system.setting');

        $source = Updater::normalizeSource((string) ($_POST['source'] ?? Updater::SOURCE_OFFICIAL));
        try {
            $info = Updater::check(15, $source);
            $_SESSION['__update_check'] = $info;
            if ($info['no_release']) {
                $message = '更新中心暂无可用发布版本';
            } elseif ($info['has_update']) {
                $message = '发现新版本 v' . $info['latest'];
            } else {
                $message = '当前已是最新版本（v' . $info['current'] . '）';
            }
            if (is_ajax()) {
                json_response(['ok' => true, 'message' => $message, 'redirect' => url('/settings')]);
            }
            flash('success', $message);
            redirect('/settings');
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (is_ajax()) {
                json_response(['ok' => false, 'message' => $msg], 422);
            }
            flash('error', $msg);
            redirect('/settings');
        }
    }

    public function applyUpdate(): void
    {
        Acl::authorize('system.setting');

        @set_time_limit(300);
        ignore_user_abort(true);

        $source = Updater::normalizeSource((string) ($_POST['source'] ?? ($_SESSION['__update_check']['source'] ?? Updater::SOURCE_OFFICIAL)));
        $doneMessage = '系统已更新';
        try {
            $res = Updater::upgradeFromRemote($source);
            unset($_SESSION['__update_check']);
            ActivityLog::operation(
                '系统管理',
                '系统在线更新',
                sprintf('版本升级：v%s -> v%s（更新 %d 个文件）', $res['from'], $res['to'], $res['updated_files'])
            );
            $doneMessage = sprintf('更新完成：v%s → v%s（更新 %d 个文件）', $res['from'], $res['to'], $res['updated_files']);
            if (is_ajax()) {
                json_response(['ok' => true, 'message' => $doneMessage, 'redirect' => url('/settings')]);
            }
            flash('success', $doneMessage);
            redirect('/settings');
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (is_ajax()) {
                json_response(['ok' => false, 'message' => $msg], 422);
            }
            flash('error', $msg);
            redirect('/settings');
        }
    }

    public function clearDemo(): void
    {
        Acl::authorize('system.setting');

        $currentUser = \App\Support\Auth::user();
        $keepId = $currentUser ? (int) $currentUser['id'] : null;
        $stats = \App\Support\Installer::clearDemoData($keepId);

        $extra = !empty($stats['pooled']) ? sprintf('，退回公海池 %d 条原演示账号名下的客资', (int) $stats['pooled']) : '';
        $msg = sprintf('已清除演示数据：删除 %d 条演示客资、%d 个演示账号%s。', $stats['customers'], $stats['users'], $extra);
        ActivityLog::operation('系统管理', '清除演示数据', $msg);

        if (is_ajax()) {
            json_response(['ok' => true, 'message' => $msg, 'redirect' => url('/settings')]);
        }
        flash('success', $msg);
        redirect('/settings');
    }

    /**
     * 手动上传/配置安卓 App APK，自动更新 storage/app/latest.json
     */
    public function saveAppRelease(): void
    {
        Acl::authorize('system.setting');

        $versionName = trim((string) ($_POST['version_name'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $apkUrl = trim((string) ($_POST['apk_url'] ?? ''));

        if ($versionName === '' || !preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,31}$/D', $versionName)) {
            flash('error', '请填写合法的 App 版本号（如 1.0.1，仅允许字母、数字、点、横线与下划线）');
            redirect('/settings');
        }
        $versionCode = (int) ($_POST['version_code'] ?? 0);
        if ($versionCode <= 0) {
            $versionCode = Updater::versionCode($versionName);
        }
        $versionCode = max(1, $versionCode);

        $appDir = BASE_PATH . '/storage/app';
        if (!is_dir($appDir) && !@mkdir($appDir, 0755, true) && !is_dir($appDir)) {
            flash('error', '无法创建 storage/app 目录');
            redirect('/settings');
        }

        if (!empty($_FILES['apk_file']['name']) && (int) ($_FILES['apk_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $origName = (string) $_FILES['apk_file']['name'];
            $tmpPath = (string) $_FILES['apk_file']['tmp_name'];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if ($ext !== 'apk') {
                flash('error', '仅支持上传 .apk 安装包文件');
                redirect('/settings');
            }
            $dlDir = BASE_PATH . '/public/downloads';
            if (!is_dir($dlDir) && !@mkdir($dlDir, 0755, true) && !is_dir($dlDir)) {
                flash('error', '无法创建 public/downloads 目录');
                redirect('/settings');
            }
            $target = $dlDir . '/crm-rec.apk';
            if (!@move_uploaded_file($tmpPath, $target)) {
                flash('error', '保存 APK 文件失败，请检查目录写权限');
                redirect('/settings');
            }
            $apkUrl = url('downloads/crm-rec.apk');
            if (strpos($apkUrl, 'http://') !== 0 && strpos($apkUrl, 'https://') !== 0) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $apkUrl = $scheme . '://' . $host . '/' . ltrim($apkUrl, '/');
            }
        }

        if ($apkUrl !== '') {
            $urlScheme = strtolower((string) parse_url($apkUrl, PHP_URL_SCHEME));
            if (!in_array($urlScheme, ['http', 'https'], true) || !filter_var($apkUrl, FILTER_VALIDATE_URL)) {
                flash('error', 'APK 下载地址必须是合法的 http(s) 链接');
                redirect('/settings');
            }
        }

        $meta = [
            'version_code' => $versionCode,
            'version_name' => $versionName,
            'apk_url'      => $apkUrl,
            'notes'        => $notes,
            'updated_at'   => date('Y-m-d H:i:s'),
        ];
        file_put_contents($appDir . '/latest.json', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");

        $msg = "已同步安卓 App 版本 v{$versionName}（code={$versionCode}）";
        ActivityLog::operation('系统管理', '发布安卓 App 版本', $msg);
        flash('success', $msg);
        redirect('/settings');
    }

    /**
     * 从 GitHub Release 自动获取最新 .apk 资产并写入 storage/app/latest.json
     */
    public function syncAppFromGithub(): void
    {
        Acl::authorize('system.setting');

        $reply = static function (bool $ok, string $msg): void {
            if (is_ajax()) {
                json_response(['ok' => $ok, 'message' => $msg, 'redirect' => url('/settings')], $ok ? 200 : 422);
            }
            flash($ok ? 'success' : 'error', $msg);
            redirect('/settings');
        };

        $repo = trim((string) config('updates.github_repo', Updater::DEFAULT_GITHUB_REPO));
        if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/D', $repo)) {
            $repo = Updater::DEFAULT_GITHUB_REPO;
        }
        $url = 'https://api.github.com/repos/' . $repo . '/releases/latest';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Accept: application/vnd.github+json', 'User-Agent: deshuixiaozhu-scrm'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $status !== 200) {
            $reply(false, '获取 GitHub Release 失败：' . ($err !== '' ? $err : "HTTP {$status}"));
        }
        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            $reply(false, 'GitHub Release 返回格式无效');
        }
        $apkUrl = '';
        foreach (($data['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            if (str_ends_with(strtolower($name), '.apk')) {
                $apkUrl = (string) ($asset['browser_download_url'] ?? '');
                break;
            }
        }
        if ($apkUrl === '' || !preg_match('~^https://~i', $apkUrl)) {
            $reply(false, '最新 GitHub Release 中未找到有效的 .apk 安装包资产');
        }

        $tag = ltrim(trim((string) ($data['tag_name'] ?? '')), 'vV');
        if (!preg_match(Updater::VERSION_PATTERN, $tag)) {
            $reply(false, 'GitHub Release 的版本号格式无效：' . $tag);
        }
        $appDir = BASE_PATH . '/storage/app';
        if (!is_dir($appDir) && !@mkdir($appDir, 0755, true) && !is_dir($appDir)) {
            $reply(false, '无法创建 storage/app 目录');
        }
        $metaFile = $appDir . '/latest.json';
        $versionCode = max(1, Updater::versionCode($tag));
        $meta = [
            'version_code' => $versionCode,
            'version_name' => $tag,
            'apk_url'      => $apkUrl,
            'notes'        => trim((string) ($data['body'] ?? '')),
            'updated_at'   => date('Y-m-d H:i:s'),
        ];
        file_put_contents($metaFile, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");

        $msg = "已从 GitHub Release 同步 App 版本 v{$tag}（code={$versionCode}）";
        ActivityLog::operation('系统管理', '从 GitHub 同步 App 版本', $msg);
        $reply(true, $msg);
    }
}
