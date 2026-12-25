<?php

namespace App\Controllers;

use App\Support\Auth;
use App\Support\Database;
use App\Support\Installer;
use App\Support\Validator;

/**
 * 首次安装向导
 */
class InstallController extends Controller
{
    protected bool $authRequired = false;
    protected bool $requireInstalled = false;

    public function index(): void
    {
        if (Installer::isInstalled()) {
            if (\App\Support\Auth::check()) {
                redirect('/');
            }
            flash('info', '系统已安装，请直接登录');
            redirect('/login');
        }

        $this->view('install.index', [
            'title'    => '系统安装',
            'dbDriver' => config('database.driver'),
            'errors'   => take_errors(),
            'logs'     => null,
        ], null);
    }

    public function run(): void
    {
        if (Installer::isInstalled()) {
            redirect('/login');
        }

        $token = (string) ($_POST['_token'] ?? '');
        if ($token === '' || !hash_equals((string) ($_SESSION['__csrf'] ?? ''), $token)) {
            abort(419, '页面已过期，请重新提交。');
        }

        $data = [
            'admin_username' => (string) input('admin_username', 'admin'),
            'admin_password' => (string) input('admin_password', ''),
            'admin_name'     => (string) input('admin_name', '系统管理员'),
            'demo'           => (bool) input('demo', false),
        ];

        $validator = Validator::make($data)
            ->required('admin_username', '管理员账号')
            ->username('admin_username', '管理员账号')
            ->required('admin_password', '管理员密码')
            ->length('admin_password', '管理员密码', (int) config('security.password_min', 6), 50);

        if ($validator->fails()) {
            $this->redirectWithErrors('/install', $validator->errors(), [
                'admin_username' => $data['admin_username'],
                'admin_name'     => $data['admin_name'],
                'demo'           => $data['demo'],
            ]);
        }

        try {
            $logs = Installer::install($data);
        } catch (\Throwable $e) {
            $this->view('install.index', [
                'title'    => '系统安装',
                'dbDriver' => config('database.driver'),
                'errors'   => ['install' => '安装失败：' . $e->getMessage()],
                'logs'     => null,
            ], null);
            return;
        }

        Database::reset();
        $admin = \App\Models\User::findByUsername($data['admin_username']);
        if ($admin) {
            Auth::login((int) $admin['id']);
        }

        $this->view('install.index', [
            'title'    => '安装完成',
            'dbDriver' => config('database.driver'),
            'errors'   => [],
            'logs'     => $logs,
        ], null);
    }
}
