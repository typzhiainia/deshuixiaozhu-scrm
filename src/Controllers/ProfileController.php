<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;
use App\Support\Validator;

class ProfileController extends Controller
{
    public function index(): void
    {
        $user = Auth::user();
        $userId = (int) $user['id'];

        $stats = [
            'total'      => (int) Database::value('SELECT COUNT(*) FROM customers WHERE assigned_to = ?', [$userId], 0),
            'following'  => (int) Database::value('SELECT COUNT(*) FROM customers WHERE assigned_to = ? AND status IN (\'following\', \'intent\')', [$userId], 0),
            'deal'       => (int) Database::value('SELECT COUNT(*) FROM customers WHERE assigned_to = ? AND status = \'deal\'', [$userId], 0),
            'followups'  => FollowUp::countInRange(['user_id' => $userId]),
            'today'      => FollowUp::todayCount(),
        ];

        $this->view('profile.index', [
            'title' => '个人中心',
            'user'  => $user,
            'stats' => $stats,
            'errors' => take_errors(),
            'claimLimit' => User::claimLimit($user),
            'claimedToday' => User::claimedToday($userId),
        ]);
    }

    public function update(): void
    {
        $user = Auth::user();
        $data = [
            'real_name' => (string) input('real_name', ''),
            'phone'     => (string) input('phone', ''),
            'email'     => (string) input('email', ''),
        ];

        $validator = Validator::make($data)
            ->required('real_name', '姓名')
            ->length('real_name', '姓名', 1, 30)
            ->phone('phone', '手机号')
            ->email('email', '邮箱');

        if ($validator->fails()) {
            $this->redirectWithErrors('/profile', $validator->errors());
        }

        User::updateById((int) $user['id'], [
            'real_name' => $data['real_name'],
            'phone'     => $data['phone'] !== '' ? $data['phone'] : null,
            'email'     => $data['email'] !== '' ? $data['email'] : null,
        ]);

        ActivityLog::operation('个人中心', '修改资料', '更新个人资料');

        if (is_ajax()) {
            json_response(['ok' => true, 'message' => '个人资料已更新']);
        }
        flash('success', '个人资料已更新');
        redirect('/profile');
    }

    public function password(): void
    {
        $user = Auth::user();
        $data = [
            'old_password' => (string) input('old_password', ''),
            'password'     => (string) input('password', ''),
            'password_confirmation' => (string) input('password_confirmation', ''),
        ];

        $validator = Validator::make($data)
            ->required('old_password', '原密码')
            ->required('password', '新密码')
            ->length('password', '新密码', (int) config('security.password_min', 6), 50)
            ->confirmed('password', '新密码');

        if ($validator->fails()) {
            $this->redirectWithErrors('/profile', $validator->errors());
        }

        $row = User::find((int) $user['id']);
        if (!password_verify($data['old_password'], (string) $row['password'])) {
            $this->redirectWithErrors('/profile', ['old_password' => '原密码不正确']);
        }

        Auth::updatePassword((int) $user['id'], $data['password']);
        ActivityLog::operation('个人中心', '修改密码', '用户修改登录密码');
        Auth::logout();

        if (is_ajax()) {
            json_response([
                'ok'       => true,
                'message'  => '密码修改成功，请重新登录',
                'redirect' => url('/login'),
            ]);
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
            session_regenerate_id(true);
        }
        flash('success', '密码修改成功，请重新登录');
        redirect('/login');
    }
}
