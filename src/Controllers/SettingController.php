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
        ]);
    }

    public function save(): void
    {
        Acl::authorize('system.setting');

        $values = [];
        $errors = [];
        foreach (Setting::EDITABLE as $key => [$min, $max]) {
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
        Setting::applyToConfig();

        ActivityLog::operation(
            '系统管理',
            '系统参数设置',
            sprintf('更新系统参数：超期回收 %d 天 / 每日领取上限 %d 条',
                $values['auto_recycle_days'],
                $values['claim_limit_per_day']
            )
        );

        flash('success', '系统参数已保存，立即生效');
        redirect('/settings');
    }

    public function checkUpdate(): void
    {
        Acl::authorize('system.setting');

        try {
            $info = Updater::check();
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

        $doneMessage = '系统已更新';
        try {
            $res = Updater::upgradeFromRemote();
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
}
