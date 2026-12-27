<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\CallRecording;
use App\Models\Customer;
use App\Services\CustomerImportService;
use App\Services\RecordingService;
use App\Support\Acl;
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

    /** Token 有效期（天），过期需重新登录 */
    private const TOKEN_TTL = 30;

    // ------------------------------------------------------------------
    //  认证
    // ------------------------------------------------------------------

    public function login(): void
    {
        $body = $this->body();
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        $error = Auth::attempt($username, $password, 'api', false);
        if ($error !== null) {
            $this->fail($error, 422);
        }

        // token 落 user_tokens 表：同一账号多设备各自持有独立 token，互不影响
        $userId = (int) Auth::id();
        $token = bin2hex(random_bytes(32));
        $client = mb_substr((string) ($body['client'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 120);
        Database::insert('user_tokens', [
            'user_id'      => $userId,
            'token'        => $token,
            'client'       => $client !== '' ? $client : null,
            'created_at'   => now(),
            'last_used_at' => now(),
            'expires_at'   => date('Y-m-d H:i:s', time() + self::TOKEN_TTL * 86400),
        ]);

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
        $this->requireToken();
        // 只注销当前设备的 token，其他设备不受影响
        $token = trim((string) ($_SERVER['HTTP_X_API_TOKEN'] ?? ($_GET['access_token'] ?? '')));
        if ($token !== '') {
            Database::delete('user_tokens', 'token = ?', [$token]);
        }
        $this->ok(['message' => '已退出']);
    }

    // ------------------------------------------------------------------
    //  业务数据
    // ------------------------------------------------------------------

    /**
     * 工作台：统计卡片 + 快捷入口数据（与 Web 端 Dashboard 同口径）
     */
    public function dashboard(): void
    {
        $user = $this->requireToken();
        if (!\App\Support\Acl::can('customer.view')) {
            $this->fail('您没有查看客资的权限', 403);
        }

        $statusSummary = Customer::statusSummary([]);
        $total = array_sum($statusSummary);

        $todayCreated = (int) Database::value(
            'SELECT COUNT(*) FROM customers WHERE created_at >= ? AND created_at <= ?' . $this->rawScope(),
            array_merge([today() . ' 00:00:00', today() . ' 23:59:59'], $this->scopeParams()),
            0
        );
        $pendingFollow = (int) Database::value(
            'SELECT COUNT(*) FROM customers WHERE assigned_to IS NOT NULL AND next_follow_at IS NOT NULL AND next_follow_at <= ?' . $this->rawScope(),
            array_merge([now()], $this->scopeParams()),
            0
        );
        $dealAmount = (float) Database::value(
            "SELECT COALESCE(SUM(COALESCE(deal_amount, 0)), 0) FROM customers WHERE status = 'deal'" . $this->rawScope(),
            $this->scopeParams(),
            0
        );
        $poolCount = Acl::canViewPool()
            ? (int) Database::value('SELECT COUNT(*) FROM customers WHERE assigned_to IS NULL', [], 0)
            : 0;

        $stalledDays = (int) config('business.auto_recycle_days', 15);
        $stalledCount = count(Customer::stalledList($stalledDays, 500));

        // 提醒数：今日待跟进 + 已逾期
        $dueToday = Customer::paginate(['next_from' => today(), 'next_to' => today()], 1, 1);
        $overdue = Customer::paginate(['next_to' => date('Y-m-d', strtotime('-1 day'))], 1, 1);

        $this->ok([
            'stats' => [
                'total'          => $total,
                'today_created'  => $todayCreated,
                'pending_follow' => $pendingFollow,
                'deal_count'     => $statusSummary['deal'] ?? 0,
                'deal_amount'    => round($dealAmount, 2),
                'pool_count'     => $poolCount,
                'stalled_count'  => $stalledCount,
                'stalled_days'   => $stalledDays,
                'due_today'      => $dueToday['total'],
                'overdue'        => $overdue['total'],
            ],
            'can_view_pool' => Acl::canViewPool(),
            'statuses'      => $this->statusOptions(),
        ]);
    }

    public function customerDetail(string $id): void
    {
        $this->requireToken();
        if (!\App\Support\Acl::can('customer.view')) {
            $this->fail('您没有查看客资的权限', 403);
        }

        $customer = Customer::findDetail((int) $id);
        if (!$customer || !\App\Support\Acl::canAccessCustomer($customer)) {
            $this->fail('客资不存在或不在您的数据权限范围内', 404);
        }

        $statuses = (array) config('business.statuses', []);
        $priorities = (array) config('business.priorities', []);
        $intents = (array) config('business.intents', []);

        $nextStatuses = array_values(array_map(static function ($key) use ($statuses) {
            return ['key' => $key, 'label' => $statuses[$key]['label'] ?? $key];
        }, \App\Services\CustomerService::nextStatuses((string) $customer['status'])));

        $followups = array_map(static function (array $f) {
            return [
                'id'             => (int) $f['id'],
                'user_name'      => $f['user_name'],
                'follow_type'    => $f['follow_type'],
                'status_after'   => $f['status_after'],
                'intent'         => $f['intent'],
                'content'        => $f['content'],
                'follow_at'      => $f['follow_at'],
                'next_follow_at' => $f['next_follow_at'],
            ];
        }, \App\Models\FollowUp::listByCustomer((int) $customer['id'], 100));

        $logs = array_map(static function (array $l) {
            return [
                'action'      => \App\Models\ActivityLog::actionLabel($l['action']),
                'operator'    => $l['operator_name'] ?: '系统',
                'reason'      => $l['reason'],
                'created_at'  => $l['created_at'],
            ];
        }, array_slice(\App\Models\ActivityLog::customerLogs((int) $customer['id'], 20), 0, 20));

        $this->ok([
            'customer' => [
                'id'             => (int) $customer['id'],
                'name'           => $customer['name'],
                'contact'        => $customer['contact'],
                'phone'          => $customer['phone'],
                'phone_area'     => \App\Support\PhoneArea::compose($customer['phone_province'] ?? null, $customer['phone_city'] ?? null),
                'wechat'         => $customer['wechat'],
                'email'          => $customer['email'],
                'company'        => $customer['company'],
                'industry'       => $customer['industry'],
                'region'         => $customer['region'],
                'source'         => $customer['source'],
                'intent'         => $customer['intent'],
                'intent_label'   => $customer['intent'] ? ($intents[$customer['intent']]['label'] ?? $customer['intent']) : null,
                'status'         => $customer['status'],
                'status_label'   => $statuses[$customer['status']]['label'] ?? $customer['status'],
                'priority'       => $customer['priority'],
                'priority_label' => $priorities[$customer['priority']]['label'] ?? $customer['priority'],
                'deal_amount'    => $customer['deal_amount'] !== null ? (float) $customer['deal_amount'] : null,
                'tags'           => Customer::tagList($customer['tags'] ?? null),
                'custom_fields'  => \App\Models\CustomField::apiPayloadForCustomer((int) $customer['id']),
                'owner_name'     => $customer['owner_name'],
                'department_name' => $customer['department_name'],
                'creator_name'   => $customer['creator_name'],
                'follow_count'   => (int) $customer['follow_count'],
                'last_follow_at' => $customer['last_follow_at'],
                'next_follow_at' => $customer['next_follow_at'],
                'remark'         => $customer['remark'],
                'created_at'     => $customer['created_at'],
                'is_pool'        => empty($customer['assigned_to']),
            ],
            'next_statuses' => $nextStatuses,
            'followups'     => $followups,
            'logs'          => $logs,
            'options'       => [
                'follow_types' => array_values((array) config('business.follow_types', [])),
                'intents'      => $this->dictOptions('intents'),
                'priorities'   => $this->dictOptions('priorities'),
                'statuses'     => $this->dictOptions('statuses'),
            ],
            'permissions' => [
                'edit'     => \App\Support\Acl::canEditCustomer($customer),
                'follow'   => \App\Support\Acl::can('followup.create') && empty($customer['assigned_to']) === false,
                'assign'   => \App\Support\Acl::can('customer.assign'),
                'recycle'  => \App\Support\Acl::can('customer.recycle') && !empty($customer['assigned_to']),
                'claim'    => \App\Support\Acl::can('customer.claim') && empty($customer['assigned_to']),
                'deal'     => \App\Support\Acl::canAny(['customer.assign', 'report.view']),
            ],
        ]);
    }

    public function addFollowUp(string $id): void
    {
        $this->requireToken();
        $customerId = (int) $id;
        $customer = Customer::findDetail($customerId);
        if (!$customer || !\App\Support\Acl::canAccessCustomer($customer)) {
            $this->fail('客资不存在或不在您的数据权限范围内', 404);
        }

        $body = $this->body();
        $content = trim((string) ($body['content'] ?? ''));
        if (mb_strlen($content) < 2) {
            $this->fail('请填写跟进备注（至少 2 个字）', 422);
        }

        $data = [
            'follow_type'    => (string) ($body['follow_type'] ?? ''),
            'status_after'   => (string) ($body['status_after'] ?? ''),
            'intent'         => (string) ($body['intent'] ?? ''),
            'content'        => $content,
            'next_follow_at' => (string) ($body['next_follow_at'] ?? ''),
        ];

        try {
            \App\Services\CustomerService::addFollowUp($customerId, $data);
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 422);
        } catch (\Throwable $e) {
            $this->fail('保存失败：' . $e->getMessage(), 500);
        }
        $this->ok(['message' => '跟进记录已保存']);
    }

    public function changeStatus(string $id): void
    {
        $this->requireToken();
        $customerId = (int) $id;
        $customer = Customer::findDetail($customerId);
        if (!$customer || !\App\Support\Acl::canAccessCustomer($customer)) {
            $this->fail('客资不存在或不在您的数据权限范围内', 404);
        }

        $body = $this->body();
        try {
            \App\Services\CustomerService::changeStatus(
                $customerId,
                (string) ($body['status'] ?? ''),
                (string) ($body['remark'] ?? ''),
                $body['deal_amount'] ?? null
            );
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $this->ok(['message' => '客户状态已更新']);
    }

    public function changePriority(string $id): void
    {
        $this->requireToken();
        $customerId = (int) $id;
        $customer = Customer::findDetail($customerId);
        if (!$customer || !\App\Support\Acl::canAccessCustomer($customer)) {
            $this->fail('客资不存在或不在您的数据权限范围内', 404);
        }
        $body = $this->body();
        try {
            \App\Services\CustomerService::changePriority($customerId, (string) ($body['priority'] ?? ''));
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $this->ok(['message' => '优先级已调整']);
    }

    public function claim(string $id): void
    {
        $this->requireToken();
        try {
            \App\Services\CustomerService::claim((int) $id);
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $this->ok(['message' => '领取成功，该客资已归入您名下']);
    }

    public function assign(string $id): void
    {
        $this->requireToken();
        $customerId = (int) $id;
        $customer = Customer::findDetail($customerId);
        if (!$customer || !Acl::canAccessCustomer($customer)) {
            $this->fail('客资不存在或不在您的数据权限范围内', 404);
        }
        $body = $this->body();
        try {
            \App\Services\CustomerService::assign($customerId, (int) ($body['assigned_to'] ?? 0), (string) ($body['reason'] ?? ''));
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $this->ok(['message' => '客资已分配']);
    }

    public function recycle(string $id): void
    {
        $this->requireToken();
        $customerId = (int) $id;
        $customer = Customer::findDetail($customerId);
        if (!$customer || !Acl::canAccessCustomer($customer)) {
            $this->fail('客资不存在或不在您的数据权限范围内', 404);
        }
        $body = $this->body();
        try {
            \App\Services\CustomerService::recycle($customerId, (string) ($body['reason'] ?? ''));
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $this->ok(['message' => '客资已回收至公海池']);
    }

    /**
     * 跟进记录列表（数据范围与 Web 端一致）
     */
    public function followups(): void
    {
        $this->requireToken();
        if (!\App\Support\Acl::can('followup.view')) {
            $this->fail('您没有查看跟进记录的权限', 403);
        }

        $filters = [];
        foreach (['keyword', 'follow_type', 'status_after'] as $key) {
            $value = query_param($key);
            if ($value !== null && $value !== '') {
                $filters[$key] = $value;
            }
        }
        $page = max(1, (int) query_param('page', 1));
        $perPage = min(100, max(5, (int) query_param('per_page', 20)));
        $result = \App\Models\FollowUp::paginate($filters, $page, $perPage);

        $items = array_map(static function (array $f) {
            return [
                'id'             => (int) $f['id'],
                'customer_id'    => (int) $f['customer_id'],
                'customer_name'  => $f['customer_name'],
                'user_name'      => $f['user_name'],
                'follow_type'    => $f['follow_type'],
                'status_after'   => $f['status_after'],
                'content'        => $f['content'],
                'follow_at'      => $f['follow_at'],
                'next_follow_at' => $f['next_follow_at'],
            ];
        }, $result['items']);

        $this->ok([
            'items' => $items,
            'total' => $result['total'],
            'page'  => $result['page'],
            'pages' => $result['pages'],
            'follow_types' => array_values((array) config('business.follow_types', [])),
        ]);
    }

    /**
     * 跟进提醒：今日待跟进 / 已逾期 / 回收预警
     */
    public function reminders(): void
    {
        $this->requireToken();
        if (!\App\Support\Acl::can('customer.view')) {
            $this->fail('您没有查看客资的权限', 403);
        }

        $map = static function (array $rows) {
            return array_map(static function (array $row) {
                return [
                    'id'             => (int) $row['id'],
                    'name'           => $row['name'],
                    'phone'          => $row['phone'],
                    'status'         => $row['status'],
                    'priority'       => $row['priority'],
                    'owner_name'     => $row['owner_name'] ?? null,
                    'next_follow_at' => $row['next_follow_at'],
                ];
            }, $rows);
        };

        $dueToday = Customer::paginate(['sort' => 'next_asc', 'next_from' => today(), 'next_to' => today()], 1, 100);
        $overdue = Customer::paginate(['sort' => 'next_asc', 'next_to' => date('Y-m-d', strtotime('-1 day'))], 1, 100);
        $stalledDays = (int) config('business.auto_recycle_days', 15);
        $stalled = array_map(static function (array $row) use ($stalledDays) {
            $ref = $row['last_follow_at'] ?? $row['assigned_at'] ?? $row['created_at'];
            $noFollowDays = $ref ? (int) floor((time() - strtotime((string) $ref)) / 86400) : $stalledDays;
            return [
                'id'             => (int) $row['id'],
                'name'           => $row['name'],
                'phone'          => $row['phone'] ?? null,
                'status'         => $row['status'] ?? null,
                'priority'       => $row['priority'] ?? null,
                'owner_name'     => $row['owner_name'] ?? null,
                'no_follow_days' => $noFollowDays,
                'days_left'      => $stalledDays - $noFollowDays,
            ];
        }, Customer::stalledList($stalledDays, 100));

        $this->ok([
            'due_today' => ['total' => $dueToday['total'], 'items' => $map($dueToday['items'])],
            'overdue'   => ['total' => $overdue['total'], 'items' => $map($overdue['items'])],
            'stalled'   => ['total' => count($stalled), 'items' => $stalled],
            'stalled_days' => $stalledDays,
        ]);
    }

    /**
     * 简版统计报表：状态分布 / 转化率 / 员工业绩
     */
    public function reports(): void
    {
        $this->requireToken();
        if (!\App\Support\Acl::can('report.view')) {
            $this->fail('您没有查看统计报表的权限', 403);
        }

        $filters = [];
        foreach (['assigned_to', 'department_id', 'created_from', 'created_to'] as $key) {
            $value = query_param($key);
            if ($value !== null && $value !== '') {
                $filters[$key] = $value;
            }
        }

        $statusSummary = Customer::statusSummary($filters);
        $total = array_sum($statusSummary);
        $deal = $statusSummary['deal'] ?? 0;

        $performance = array_map(static function (array $row) {
            return [
                'user_id'         => (int) $row['user_id'],
                'real_name'       => $row['real_name'],
                'department_name' => $row['department_name'],
                'total'           => (int) $row['total'],
                'deal_count'      => (int) $row['deal_count'],
                'deal_amount'     => (float) $row['deal_amount'],
                'deal_rate'       => ((int) $row['total']) > 0 ? round(((int) $row['deal_count']) / (int) $row['total'] * 100, 1) : 0,
            ];
        }, Customer::performanceByUser($filters));

        $this->ok([
            'total'        => $total,
            'status_summary' => $statusSummary,
            'deal_count'   => $deal,
            'conversion'   => $total > 0 ? round($deal / $total * 100, 1) : 0,
            'deal_amount'  => round((float) array_sum(array_column($performance, 'deal_amount')), 2),
            'performance'  => $performance,
            'statuses'     => $this->dictOptions('statuses'),
        ]);
    }

    public function profile(): void
    {
        $user = $this->requireToken();
        $this->ok([
            'user' => [
                'id'          => (int) $user['id'],
                'username'    => $user['username'],
                'real_name'   => $user['real_name'],
                'role_name'   => $user['role_name'] ?? '',
                'department'  => $user['department_name'] ?? '',
                'last_login_at' => $user['last_login_at'],
            ],
        ]);
    }

    public function changePassword(): void
    {
        $user = $this->requireToken();
        $body = $this->body();
        $old = (string) ($body['old_password'] ?? '');
        $new = (string) ($body['new_password'] ?? '');
        $confirm = (string) ($body['confirm_password'] ?? '');

        $min = (int) config('security.password_min', 6);
        if (!password_verify($old, (string) $user['password'])) {
            $this->fail('原密码不正确', 422);
        }
        if (strlen($new) < $min) {
            $this->fail('新密码至少 ' . $min . ' 位', 422);
        }
        if ($new !== $confirm) {
            $this->fail('两次输入的新密码不一致', 422);
        }

        $currentToken = trim((string) ($_SERVER['HTTP_X_API_TOKEN'] ?? ($_GET['access_token'] ?? '')));
        Auth::updatePassword((int) $user['id'], $new, $currentToken !== '' ? $currentToken : null);
        ActivityLog::operation('个人中心', '修改密码', '通过小程序修改登录密码');
        $this->ok(['message' => '密码已更新']);
    }

    // ------------------------------------------------------------------
    //  内部方法
    // ------------------------------------------------------------------

    private function statusOptions(): array
    {
        $out = [];
        foreach ((array) config('business.statuses', []) as $key => $meta) {
            $out[] = ['key' => $key, 'label' => $meta['label'] ?? $key, 'tone' => $meta['tone'] ?? 'neutral'];
        }
        return $out;
    }

    private function dictOptions(string $name): array
    {
        $out = [];
        foreach ((array) config('business.' . $name, []) as $key => $meta) {
            $out[] = ['key' => (string) $key, 'label' => is_array($meta) ? ($meta['label'] ?? $key) : (string) $meta];
        }
        return $out;
    }

    private function rawScope(): string
    {
        [$sql] = \App\Support\Acl::customerScope('customers');
        return $sql === '' ? '' : ' AND ' . $sql;
    }

    private function scopeParams(): array
    {
        [, $params] = \App\Support\Acl::customerScope('customers');
        return $params;
    }

    public function customers(): void
    {
        $this->requireToken();
        if (!\App\Support\Acl::can('customer.view')) {
            $this->fail('您没有查看客资的权限', 403);
        }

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
        // 无公海可见权限时，scope=pool 与 assigned_to=none 均明确拒绝，避免越权浏览公海
        if ((($filters['scope'] ?? '') === 'pool' || ($filters['assigned_to'] ?? '') === 'none') && !Acl::canViewPool()) {
            $this->fail('您没有查看公海客资的权限', 403);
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
                'tags'           => Customer::tagList($row['tags'] ?? null),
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
    //  通话录音
    // ------------------------------------------------------------------

    /**
     * 录音列表（GET /api/recordings）
     */
    public function recordings(): void
    {
        $this->requireToken();
        if (!Acl::can('recording.view')) {
            $this->fail('您没有查看通话录音的权限', 403);
        }

        $filters = [];
        foreach (['keyword', 'customer_id', 'user_id', 'status', 'direction', 'date_from', 'date_to'] as $key) {
            $value = query_param($key);
            if ($value !== null && $value !== '') {
                $filters[$key] = $value;
            }
        }

        $page = max(1, (int) query_param('page', 1));
        $perPage = min(100, max(5, (int) query_param('per_page', 20)));
        $result = CallRecording::paginate($filters, $page, $perPage);

        $items = array_map(static function (array $row) {
            $analysis = null;
            if (!empty($row['analysis'])) {
                $decoded = json_decode((string) $row['analysis'], true);
                $analysis = is_array($decoded) ? $decoded : null;
            }
            return [
                'id'              => (int) $row['id'],
                'customer_id'     => $row['customer_id'] !== null ? (int) $row['customer_id'] : null,
                'customer_name'   => $row['customer_name'],
                'phone'           => $row['phone'],
                'direction'       => $row['direction'],
                'call_time'       => $row['call_time'],
                'duration'        => (int) $row['duration'],
                'status'          => $row['status'],
                'error'           => $row['error'],
                'user_name'       => $row['user_name'],
                'analysis'        => $analysis,
                'followup_id'     => $row['followup_id'] !== null ? (int) $row['followup_id'] : null,
            ];
        }, $result['items']);

        $this->ok([
            'items' => $items,
            'total' => $result['total'],
            'page'  => $result['page'],
            'pages' => $result['pages'],
        ]);
    }

    /**
     * 上传录音（POST /api/recordings，multipart/form-data：file + phone/call_time/...）
     */
    public function storeRecording(): void
    {
        $this->requireToken();
        if (!Acl::can('recording.upload')) {
            $this->fail('您没有上传通话录音的权限', 403);
        }

        $file = $_FILES['file'] ?? null;
        $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            $this->fail('录音文件超过服务器上传大小限制（upload_max_filesize=' . ini_get('upload_max_filesize') . '）', 413);
        }
        if (!$file || $uploadError !== UPLOAD_ERR_OK) {
            $this->fail('请上传录音文件（字段名 file）', 422);
        }

        $data = $_POST;
        if (isset($data['transcript']) && $data['transcript'] === '') {
            unset($data['transcript']);
        }

        try {
            $recording = RecordingService::upload($file, $data);
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), 422);
        }

        $analysis = null;
        if (!empty($recording['analysis'])) {
            $decoded = json_decode((string) $recording['analysis'], true);
            $analysis = is_array($decoded) ? $decoded : null;
        }

        $this->ok([
            'recording' => [
                'id'          => (int) $recording['id'],
                'customer_id' => $recording['customer_id'] !== null ? (int) $recording['customer_id'] : null,
                'status'      => $recording['status'],
                'error'       => $recording['error'],
                'followup_id' => $recording['followup_id'] !== null ? (int) $recording['followup_id'] : null,
                'analysis'    => $analysis,
            ],
        ]);
    }

    /**
     * 录音详情（GET /api/recordings/{id}）
     */
    public function recordingDetail(string $id): void
    {
        $this->requireToken();
        if (!Acl::can('recording.view')) {
            $this->fail('您没有查看通话录音的权限', 403);
        }

        $recording = CallRecording::findDetail((int) $id);
        if (!$recording || !RecordingService::canView($recording)) {
            $this->fail('录音不存在或不在您的数据范围内', 404);
        }

        $analysis = null;
        if (!empty($recording['analysis'])) {
            $decoded = json_decode((string) $recording['analysis'], true);
            $analysis = is_array($decoded) ? $decoded : null;
        }

        $this->ok([
            'recording' => [
                'id'              => (int) $recording['id'],
                'customer_id'     => $recording['customer_id'] !== null ? (int) $recording['customer_id'] : null,
                'customer_name'   => $recording['customer_name'],
                'phone'           => $recording['phone'],
                'direction'       => $recording['direction'],
                'call_time'       => $recording['call_time'],
                'duration'        => (int) $recording['duration'],
                'status'          => $recording['status'],
                'error'           => $recording['error'],
                'transcript'      => $recording['transcript'],
                'analysis'        => $analysis,
                'followup_id'     => $recording['followup_id'] !== null ? (int) $recording['followup_id'] : null,
                'user_name'       => $recording['user_name'],
            ],
        ]);
    }

    /**
     * 播放录音（GET /api/recordings/{id}/audio）
     */
    public function recordingAudio(string $id): void
    {
        $this->requireToken();
        if (!Acl::can('recording.view')) {
            $this->fail('您没有查看通话录音的权限', 403);
        }

        $recording = CallRecording::findDetail((int) $id);
        if (!$recording || !RecordingService::canView($recording)) {
            $this->fail('录音不存在或不在您的数据范围内', 404);
        }

        RecordingService::stream($recording);
    }

    /**
     * 推送转写文本（POST /api/recordings/{id}/transcript）
     */
    public function recordingTranscript(string $id): void
    {
        $this->requireToken();
        $recording = CallRecording::findDetail((int) $id);
        if (!$recording || !RecordingService::canView($recording)) {
            $this->fail('录音不存在或不在您的数据范围内', 404);
        }
        if (!RecordingService::canAnalyze($recording)) {
            $this->fail('您没有分析该录音的权限', 403);
        }

        $body = $this->body();
        $transcript = trim((string) ($body['transcript'] ?? ''));
        if ($transcript === '') {
            $this->fail('请传入转写文本（transcript）', 422);
        }

        try {
            RecordingService::setTranscript((int) $id, $transcript);
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), 422);
        }

        $recording = CallRecording::findDetail((int) $id) ?? [];
        $analysis = null;
        if (!empty($recording['analysis'])) {
            $decoded = json_decode((string) $recording['analysis'], true);
            $analysis = is_array($decoded) ? $decoded : null;
        }

        $this->ok([
            'recording' => [
                'id'          => (int) $id,
                'status'      => $recording['status'] ?? 'pending',
                'error'       => $recording['error'] ?? null,
                'followup_id' => ($recording['followup_id'] ?? null) !== null ? (int) $recording['followup_id'] : null,
                'analysis'    => $analysis,
            ],
        ]);
    }

    // ------------------------------------------------------------------
    //  内部方法
    // ------------------------------------------------------------------

    /**
     * Token 鉴权；通过后仅在当前进程内绑定到对应员工（不触碰 Web Session Cookie）
     *
     * token 存于 user_tokens 表，支持多设备并存；过期（默认 30 天）后需重新登录。
     */
    private function requireToken(): array
    {
        $token = $_SERVER['HTTP_X_API_TOKEN'] ?? ($_GET['access_token'] ?? '');
        $token = trim((string) $token);
        if ($token === '') {
            $this->fail('缺少 X-Api-Token 请求头', 401);
        }

        $row = Database::one(
            'SELECT u.*, ut.id AS token_id, ut.last_used_at, ut.expires_at
             FROM user_tokens ut
             INNER JOIN users u ON u.id = ut.user_id
             WHERE ut.token = ? AND u.status = 1',
            [$token]
        );
        if (!$row) {
            $this->fail('令牌无效或已失效，请重新登录', 401);
        }
        if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            Database::delete('user_tokens', 'token = ?', [$token]);
            $this->fail('登录已过期，请重新登录', 401);
        }

        // 节流更新最近使用时间：距上次超过 1 分钟才写库，避免高频请求带来的写放大
        $now = time();
        if (empty($row['last_used_at']) || strtotime((string) $row['last_used_at']) < $now - 60) {
            Database::run('UPDATE user_tokens SET last_used_at = ? WHERE id = ?', [date('Y-m-d H:i:s', $now), (int) $row['token_id']]);
        }

        // 无状态绑定当前用户上下文，Auth::user() / Acl 在后续处理中即可正常工作
        $user = Auth::actingAs((int) $row['id']);
        if (!$user) {
            $this->fail('令牌无效或账号已停用，请重新登录', 401);
        }
        return $user;
    }

    /**
     * 请求体：兼容 application/json 与表单（wx.request / wx.uploadFile）
     */
    /**
     * GET /api/app/version —— 安卓 App 版本检查接口（优先读取 storage/app/latest.json）
     */
    public function appVersion(): void
    {
        $meta = [
            'version_code' => 1,
            'version_name' => \App\Support\Updater::currentVersion(),
            'apk_url'      => '',
            'notes'        => '',
        ];
        $file = BASE_PATH . '/storage/app/latest.json';
        if (is_file($file)) {
            $raw = json_decode((string) file_get_contents($file), true);
            if (is_array($raw)) {
                $meta['version_code'] = max(1, (int) ($raw['version_code'] ?? $meta['version_code']));
                $meta['version_name'] = trim((string) ($raw['version_name'] ?? $meta['version_name']));
                $meta['apk_url']      = trim((string) ($raw['apk_url'] ?? ''));
                $meta['notes']        = trim((string) ($raw['notes'] ?? ''));
            }
        }
        $this->ok($meta);
    }

    /**
     * GET /api/reports/calls —— 电销通话统计看板（通次、时长、有效通话、质检预警、员工排行）
     */
    public function callReport(): void
    {
        $this->requireToken();
        if (!Acl::can('report.view')) {
            $this->fail('您没有查看统计报表的权限', 403);
        }

        $filters = [];
        foreach (['user_id', 'date_from', 'date_to', 'direction'] as $key) {
            $value = query_param($key);
            if ($value !== null && $value !== '') {
                $filters[$key] = $value;
            }
        }
        $validSeconds = query_param('valid_seconds');
        $stats = CallRecording::callStats($filters, $validSeconds !== null && is_numeric($validSeconds) ? (int) $validSeconds : null);
        $this->ok(['stats' => $stats]);
    }

    /**
     * POST /api/webhooks/leads —— 通用外部线索接收口（需配置 webhook_secret）
     *
     * 鉴权：Header `X-Webhook-Secret` 或查询参数 `?secret=`
     * 请求体：JSON 或表单，支持 name/phone/company/wechat/industry/region/source/remark/tags
     */
    public function webhookLead(): void
    {
        $configured = trim((string) \App\Support\Setting::get('webhook_secret', ''));
        if ($configured === '') {
            $this->fail('系统尚未启用外部线索 Webhook（请在后台系统参数设置 webhook_secret）', 403);
        }

        $provided = trim((string) ($_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? ($_GET['secret'] ?? '')));
        if ($provided === '' || !hash_equals($configured, $provided)) {
            $this->fail('Webhook 密钥校验失败', 401);
        }

        $body = $this->body();
        $name = trim((string) ($body['name'] ?? ($body['contact'] ?? '')));
        $phone = preg_replace('/[\s\-–—()]/', '', trim((string) ($body['phone'] ?? ''))) ?? '';
        if (preg_match('/^\+?86(1[3-9]\d{9})$/', $phone, $m)) {
            $phone = $m[1];
        }
        if ($name === '' && $phone === '') {
            $this->fail('至少需要提供客户姓名（name）或手机号（phone）', 422);
        }
        if ($name === '') {
            $name = '线索-' . substr($phone, -4);
        }

        // 手机号去重
        if ($phone !== '') {
            $exists = Customer::findByPhone($phone);
            if ($exists) {
                $this->ok([
                    'duplicate'   => true,
                    'customer_id' => (int) $exists['id'],
                    'message'     => '手机号已存在，已跳过重复入库',
                ]);
            }
        }

        $now = now();
        $row = Customer::attachPhoneArea([
            'name'         => mb_substr($name, 0, 60),
            'contact'      => mb_substr((string) ($body['contact'] ?? $name), 0, 60),
            'phone'        => $phone !== '' ? $phone : null,
            'wechat'       => !empty($body['wechat']) ? trim((string) $body['wechat']) : null,
            'email'        => !empty($body['email']) ? trim((string) $body['email']) : null,
            'company'      => !empty($body['company']) ? trim((string) $body['company']) : null,
            'industry'     => !empty($body['industry']) ? trim((string) $body['industry']) : null,
            'region'       => !empty($body['region']) ? trim((string) $body['region']) : null,
            'source'       => !empty($body['source']) ? trim((string) $body['source']) : '外部Webhook',
            'status'       => 'pool',
            'priority'     => in_array((string) ($body['priority'] ?? ''), ['low', 'medium', 'high', 'urgent'], true) ? (string) $body['priority'] : 'medium',
            'tags'         => Customer::normalizeTags((string) ($body['tags'] ?? '')),
            'remark'       => !empty($body['remark']) ? trim((string) $body['remark']) : null,
            'follow_count' => 0,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        $customerId = Customer::insert($row);
        $assignedTo = \App\Services\CustomerService::autoAssign($customerId);

        ActivityLog::customerLog($customerId, 'create', [
            'operator_id'   => null,
            'operator_name' => 'Webhook',
            'reason'        => '外部线索接入（来源：' . ($row['source'] ?? '外部Webhook') . '）',
        ]);

        \App\Support\Notifier::send(
            '新线索接入',
            "客户：{$name}\n电话：" . ($phone ?: '—') . "\n来源：" . ($row['source'] ?? '外部Webhook')
            . ($assignedTo ? "\n已自动分配给员工 #{$assignedTo}" : "\n已进入公海池")
        );

        $this->ok([
            'duplicate'   => false,
            'customer_id' => $customerId,
            'assigned_to' => $assignedTo,
            'message'     => '线索接收成功',
        ], 201);
    }

    /**
     * POST /api/webhooks/leads/{channel} —— 广告平台专用回调（oceanengine / baidu / tencent / kuaishou）
     */
    public function webhookLeadByChannel(string $channel): void
    {
        $code = strtolower(trim($channel));
        if (!\App\Services\AdPlatformService::isSupported($code)) {
            $this->fail('不支持的广告平台渠道：' . $channel, 404);
        }

        $cfg = \App\Services\AdPlatformService::config($code);
        if (!$cfg['enabled']) {
            $this->fail('该广告平台接入尚未启用（请在后台「系统参数 → 广告平台线索接入」开启）', 403);
        }

        $expected = \App\Services\AdPlatformService::expectedSecret($code);
        if ($expected !== '') {
            $provided = trim((string) ($_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? ($_GET['secret'] ?? '')));
            if ($provided === '' || !hash_equals($expected, $provided)) {
                $this->fail('回调密钥校验失败', 401);
            }
        }

        $lead = \App\Services\AdPlatformService::parseWebhookPayload($code, $this->body());
        try {
            $result = \App\Services\AdPlatformService::ingestLead($lead);
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 422);
        }

        json_response(
            \App\Services\AdPlatformService::formatWebhookResponse($code, $result),
            $result['duplicate'] ? 200 : 201
        );
    }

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
