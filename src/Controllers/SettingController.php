<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Setting;

/**
 * 系统参数：管理员可调整的业务规则
 */
class SettingController extends Controller
{
    public function index(): void
    {
        Acl::authorize('system.setting');

        $this->view('settings/index', [
            'title' => '系统参数',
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
}
