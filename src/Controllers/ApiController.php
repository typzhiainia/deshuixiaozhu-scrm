<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Services\CustomerImportService;
use App\Support\Auth;
use App\Support\Database;

/**
 * 小程序 / 外部系统 JSON API
 *
 * 鉴权模型：/api/login 用账号密码换取 api_token，后续请求经
 * X-Api-Token 请求头（或 access_token 参数）携带；token 与员工一一对应，
 * 换取成功后绑定到会话上下文，数据范围 / 权限与 Web 端完全一致。
 *
 * 与 Web 端的差异：不走 Cookie 登录态与 CSRF（无浏览器环境），
 * 全部响应 JSON，鉴权失败统一 401。
 */
class ApiController extends Controller
{
    /** Token 鉴权自行处理，不要求 Cookie 登录态（也就不做 CSRF 校验） */
    protected bool $authRequired = false;

    // ------------------------------------------------------------------
    //  认证
    // ------------------------------------------------------------------

    public function login(): void
    {
        $body = $this->body();
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        $error = Auth::attempt($username, $password);
        if ($error !== null) {
            $this->fail($error, 422);
        }

        $userId = (int) Auth::id();
        $token = bin2hex(random_bytes(32));
        Database::update('users', ['api_token' => $token], 'id = ?', [$userId]);

        $user = Auth::user();
        $this->ok([
            'token'    => $token,
            'user'     => [
                'id'        => $userId,
                'username'  => $user['username'],
                'real_name' => $user['real_name'],
                'role_name' => $user['role_name'] ?? '',
                'scope'     => \App\Support\Acl::scope(),
            ],
            'permissions' => [
                'import'   => \App\Support\Acl::can('customer.import'),
                'assign'   => \App\Support\Acl::can('customer.assign'),
                'create'   => \App\Support\Acl::can('customer.create'),
            ],
        ]);
    }

    public function logout(): void
    {
        $user = $this->requireToken();
        Database::update('users', ['api_token' => null], 'id = ?', [(int) $user['id']]);
        $this->ok(['message' => '已退出']);
    }

    // ------------------------------------------------------------------
    //  业务数据
    // ------------------------------------------------------------------

    public function customers(): void
    {
        $this->requireToken();
        \App\Support\Acl::authorize('customer.view');

        $filters = [];
        foreach (['keyword', 'status', 'priority', 'intent', 'assigned_to', 'scope', 'sort'] as $key) {
            $value = query_param($key);
            if ($value !== null && $value !== '') {
                $filters[$key] = $value;
            }
        }
        if (isset($filters['scope']) && !in_array($filters['scope'], ['default', 'mine', 'pool', 'stalled'], true)) {
            unset($filters['scope']);
        }

        $page = max(1, (int) query_param('page', 1));
        $perPage = min(100, max(5, (int) query_param('per_page', 20)));
        $result = Customer::paginate($filters, $page, $perPage);

        $statuses = (array) config('business.statuses', []);
        $priorities = (array) config('business.priorities', []);
        $intents = (array) config('business.intents', []);

        $items = array_map(static function (array $row) use ($statuses, $priorities, $intents) {
            return [
                'id'             => (int) $row['id'],
                'name'           => $row['name'],
                'phone'          => $row['phone'],
                'company'        => $row['company'],
                'status'         => $row['status'],
                'status_label'   => $statuses[$row['status']]['label'] ?? $row['status'],
                'priority'       => $row['priority'],
                'priority_label' => $priorities[$row['priority']]['label'] ?? $row['priority'],
                'intent_label'   => $row['intent'] ? ($intents[$row['intent']]['label'] ?? $row['intent']) : null,
                'owner_name'     => $row['owner_name'],
                'next_follow_at' => $row['next_follow_at'],
                'created_at'     => $row['created_at'],
            ];
        }, $result['items']);

        $this->ok([
            'items' => $items,
            'total' => $result['total'],
            'page'  => $result['page'],
            'pages' => $result['pages'],
        ]);
    }

    public function assignableUsers(): void
    {
        $this->requireToken();
        $users = [];
        foreach (\App\Support\Acl::assignableUsers() as $id => $name) {
            $users[] = ['id' => (int) $id, 'name' => (string) $name];
        }
        $this->ok(['users' => $users]);
    }

    /**
     * 批量导入（multipart/form-data：file + owner_mode + assigned_to）
     */
    public function import(): void
    {
        $this->requireToken();
        \App\Support\Acl::authorize('customer.import');

        $file = $_FILES['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->fail('请上传要导入的 CSV 文件（字段名 file）', 422);
        }
        if (($file['size'] ?? 0) > CustomerImportService::LIMIT_BYTES) {
            $this->fail('文件过大，单个文件不能超过 5MB', 422);
        }

        $parsed = CustomerImportService::parse((string) $file['tmp_name']);
        if ($parsed['missing']) {
            $this->fail('CSV 缺少必需列：' . implode('、', $parsed['missing']), 422);
        }

        $ownerMode = (string) ($_POST['owner_mode'] ?? 'pool');
        if (!in_array($ownerMode, ['pool', 'user', 'column'], true)) {
            $ownerMode = 'pool';
        }
        if ($ownerMode === 'user' && !\App\Support\Acl::can('customer.assign')) {
            $ownerMode = 'self';
        }

        $report = CustomerImportService::run($parsed['rows'], $parsed['map'], [
            'owner_mode'  => $ownerMode,
            'assigned_to' => (int) ($_POST['assigned_to'] ?? 0),
        ]);
        $report['truncated'] = $parsed['truncated'];

        ActivityLog::operation(
            '客户管理',
            '导入客资',
            sprintf('API 导入客资：成功 %d 条，跳过 %d 条，失败 %d 条', $report['imported'], $report['skipped'], $report['failed'])
        );

        $this->ok(['report' => $report]);
    }

    // ------------------------------------------------------------------
    //  内部方法
    // ------------------------------------------------------------------

    /**
     * Token 鉴权；通过后将会话绑定到对应员工，后续权限 / 数据范围与 Web 端一致
     */
    private function requireToken(): array
    {
        $token = $_SERVER['HTTP_X_API_TOKEN'] ?? ($_GET['access_token'] ?? '');
        $token = trim((string) $token);
        if ($token === '') {
            $this->fail('缺少 X-Api-Token 请求头', 401);
        }

        $user = Database::one(
            'SELECT * FROM users WHERE api_token = ? AND status = 1',
            [$token]
        );
        if (!$user) {
            $this->fail('令牌无效或已失效，请重新登录', 401);
        }

        // 绑定会话上下文，Auth::user() / Acl 在后续处理中即可正常工作
        Auth::login((int) $user['id']);

        return Auth::user() ?? $user;
    }

    /**
     * 请求体：兼容 application/json 与表单（wx.request / wx.uploadFile）
     */
    private function body(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $decoded = json_decode((string) file_get_contents('php://input'), true);
            return is_array($decoded) ? $decoded : [];
        }
        return $_POST;
    }

    private function ok(array $data, int $status = 200): void
    {
        json_response(['ok' => true] + $data, $status);
    }

    private function fail(string $message, int $status = 422): void
    {
        json_response(['ok' => false, 'message' => $message], $status);
    }
}
