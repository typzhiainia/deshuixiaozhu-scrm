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
        if ($token === '' || !hash_equals((string) ($_SESSION['__csrf'] ?? ''), $token)) {
            abort(419, '页面已过期或重复提交，请返回重试。');
        }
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
     */
    protected function redirectWithErrors(string $path, array $errors, array $input = []): void
    {
        if (is_ajax()) {
            json_response([
                'ok'      => false,
                'message' => implode('；', $errors),
                'errors'  => array_values($errors),
            ], 422);
        }
        flash_errors($errors);
        flash_old($input);
        redirect($path);
    }
}
