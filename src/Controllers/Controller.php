<?php

namespace App\Controllers;

use App\Support\Auth;
use App\Support\Installer;

/**
 * 控制器基类：登录校验 / CSRF / 视图 / 筛选参数
 */
abstract class Controller
{
    /** 是否要求登录 */
    protected bool $authRequired = true;

    /** 是否要求系统已安装 */
    protected bool $requireInstalled = true;

    public function __construct()
    {
        if ($this->requireInstalled && !Installer::isInstalled()) {
            redirect('/install');
        }
        if ($this->authRequired) {
            Auth::requireLogin();
            $this->csrfCheck();
        }
    }

    /**
     * POST 请求统一校验 CSRF
     */
    protected function csrfCheck(): void
    {
        if (!is_post()) {
            return;
        }
        $token = (string) ($_POST['_token'] ?? '');
        if ($token !== '' && hash_equals((string) ($_SESSION['__csrf'] ?? ''), $token)) {
            return;
        }

        // 退出登录不因令牌过期而失败：页面开着太久、会话被回收后令牌自然对不上，
        // 若此时拒绝请求，用户会卡在「点了退出没反应」的状态里出不去。
        // 退出本身只是丢弃会话、不改动任何数据，因此这里直接完成退出。
        if (current_path() === '/logout') {
            Auth::logout();
            if (is_ajax()) {
                json_response(['ok' => true, 'message' => '已退出登录', 'redirect' => url('/login')]);
            }
            redirect('/login');
        }

        // 上传体积超过 post_max_size 时 PHP 会清空 $_POST，别误报成"页面过期"
        if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            abort(413, '提交内容过大，超过服务器限制（post_max_size），请缩小文件后重试。');
        }

        abort(419, '页面已过期或重复提交，请返回重试。');
    }

    protected function view(string $template, array $data = [], ?string $layout = 'layouts.app'): void
    {
        view($template, $data, $layout);
    }

    /**
     * 当前页码
     */
    protected function page(): int
    {
        return max(1, (int) query_param('page', 1));
    }

    protected function perPage(): int
    {
        $perPage = (int) query_param('per_page', config('app.per_page', 15));
        return min(200, max(5, $perPage));
    }

    /**
     * 收集筛选参数
     */
    protected function filters(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = query_param($key);
            if ($value !== null && $value !== '') {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /**
     * 业务操作包装：捕获业务异常并给出提示
     */
    protected function attempt(callable $callback, string $successMessage, string $redirectPath, array $query = [], ?string $failPath = null): void
    {
        try {
            $callback();
            if (is_ajax()) {
                json_response([
                    'ok'       => true,
                    'message'  => $successMessage,
                    'redirect' => url($redirectPath, $query),
                ]);
            }
            flash('success', $successMessage);
            redirect($redirectPath, $query);
        } catch (\RuntimeException $e) {
            $message = $e->getMessage();
        } catch (\Throwable $e) {
            $message = '操作失败：' . $e->getMessage();
        }

        if (is_ajax()) {
            json_response(['ok' => false, 'message' => $message], 422);
        }
        flash('error', $message);
        redirect($failPath ?? $redirectPath, $failPath === null ? $query : []);
    }

    /**
     * 校验失败时回填并返回
     *
     * AJAX 场景下 errors 保持「字段 => 提示」的结构返回：
     * 只回一个拍平的列表，前端就没法定位到底是哪个字段没过校验，
     * 用户只能看到一句笼统的「XX 不能为空」而不知道改哪里。
     */
    protected function redirectWithErrors(string $path, array $errors, array $input = []): void
    {
        if (is_ajax()) {
            json_response([
                'ok'      => false,
                'message' => implode('；', $errors),
                'errors'  => $errors,
            ], 422);
        }
        flash_errors($errors, $path);
        flash_old($input, $path);
        redirect($path);
    }
}
