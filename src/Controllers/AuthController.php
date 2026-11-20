<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Support\Auth;

class AuthController extends Controller
{
    protected bool $authRequired = false;

    public function showLogin(): void
    {
        if (Auth::check()) {
            redirect('/');
        }
        $this->view('auth.login', [
            'title' => '登录',
            'installed' => true,
        ], null);
    }

    public function login(): void
    {
        // 未登录状态下也需要 CSRF 校验
        $token = (string) ($_POST['_token'] ?? '');
        if ($token === '' || !hash_equals((string) ($_SESSION['__csrf'] ?? ''), $token)) {
            abort(419, '页面已过期或重复提交，请返回重试。');
        }

        $username = (string) input('username', '');
        $error = Auth::attempt($username, (string) input('password', ''), 'web');

        if ($error !== null) {
            if (is_ajax()) {
                json_response(['ok' => false, 'message' => $error, 'errors' => [$error]], 422);
            }
            flash('error', $error);
            flash_old(['username' => $username]);
            redirect('/login');
        }

        ActivityLog::operation('认证', '登录', '用户 ' . $username . ' 登录系统');

        if (is_ajax()) {
            json_response(['ok' => true, 'message' => '登录成功', 'redirect' => url('/')]);
        }
        redirect('/');
    }

    public function logout(): void
    {
        ActivityLog::operation('认证', '退出', '用户退出登录');
        Auth::logout();
        redirect('/login');
    }
}
