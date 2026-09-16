<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;
use App\Support\PhoneArea;

/**
 * 客资核心业务：录入 / 分配 / 回收 / 领取 / 状态流转 / 跟进
 * 业务规则不满足时抛出 \RuntimeException，由控制器转换为提示信息
 */
class CustomerService
{
    /**
     * 录入客资
     *
     * @return int 客户 ID
     */
    public static function create(array $data): int
    {
        $operator = Auth::user();
        $assignedTo = !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null;

        // 普通销售（仅本人数据范围）录入的客资默认归属自己
        if ($assignedTo === null && Acl::scope() === Acl::SCOPE_SELF) {
            $assignedTo = (int) $operator['id'];
        }

        // 非全局管理员不允许把客资直接分配给范围外的员工
        if ($assignedTo !== null && $assignedTo !== (int) $operator['id']) {
            if (!Acl::can('customer.assign')) {
                throw new \RuntimeException('您没有分配客资的权限，录入后客资将归入公海池或您本人名下');
            }
            self::assertAssignable($assignedTo);
        }

        $departmentId = null;
        if ($assignedTo !== null) {
            $owner = User::find($assignedTo);
            $departmentId = $owner['department_id'] !== null ? (int) $owner['department_id'] : null;
        } else {
            $departmentId = $operator['department_id'] !== null ? (int) $operator['department_id'] : null;
        }

        $status = (string) ($data['status'] ?? '');
        $allowedStatuses = array_keys(config('business.statuses', []));
        if ($status === '' || !in_array($status, $allowedStatuses, true)) {
            $status = $assignedTo === null ? 'pool' : 'new';
        }
        if ($assignedTo === null) {
            $status = 'pool';
        }

        $now = now();
        // 号码归属地随号码一起落库，后续筛选与统计走普通 SQL
        $area = PhoneArea::lookup($data['phone'] ?? null);

        $customerId = Customer::insert([
            'name'           => $data['name'],
            'contact'        => $data['contact'] ?? null,
            'phone'          => $data['phone'] ?? null,
            'phone_province' => $area['province'] ?? null,
            'phone_city'     => $area['city'] ?? null,
            'wechat'         => $data['wechat'] ?? null,
            'email'          => $data['email'] ?? null,
            'company'        => $data['company'] ?? null,
            'industry'       => $data['industry'] ?? null,
            'region'         => $data['region'] ?? null,
            'source'         => $data['source'] ?? null,
            'intent'         => $data['intent'] ?? null,
            'status'         => $status,
            'priority'       => $data['priority'] ?? 'medium',
            'tags'           => $data['tags'] ?? null,
            'assigned_to'    => $assignedTo,
            'assigned_at'    => $assignedTo !== null ? $now : null,
            'department_id'  => $departmentId,
            'last_follow_at' => null,
            'next_follow_at' => !empty($data['next_follow_at']) ? self::normalizeDateTime($data['next_follow_at']) : null,
            'follow_count'   => 0,
            'created_by'     => (int) $operator['id'],
            'remark'         => $data['remark'] ?? null,
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);

        ActivityLog::customerLog($customerId, 'create', [
            'to_user'     => $assignedTo,
            'to_status'   => $status,
            'reason'      => $assignedTo !== null ? '录入并分配给 ' . (User::find($assignedTo)['real_name'] ?? '') : '录入至公海池',
        ]);
        ActivityLog::operation('客户管理', '录入客资', '录入客资 #' . $customerId . '（' . $data['name'] . '）', 'customer', $customerId);

        return $customerId;
    }

    /**
     * 分配 / 转交客资
     */
    public static function assign(int $customerId, int $toUserId, string $reason = ''): void
    {
        Acl::authorize('customer.assign', '您没有分配客资的权限');

        $customer = Customer::find($customerId);
        if (!$customer) {
            throw new \RuntimeException('客资不存在');
        }
        self::assertAssignable($toUserId);

        $fromUser = $customer['assigned_to'] !== null ? (int) $customer['assigned_to'] : null;
        if ($fromUser === $toUserId) {
            throw new \RuntimeException('该客资已在目标员工名下，无需重复分配');
        }

        $owner = User::find($toUserId);
        $status = (string) $customer['status'];
        // 公海池 / 新客资 被分配后自动进入跟进中
        if (in_array($status, ['pool', 'new'], true)) {
            $status = 'following';
        }

        Customer::updateById($customerId, [
            'assigned_to'   => $toUserId,
            'assigned_at'   => now(),
            'department_id' => $owner['department_id'] !== null ? (int) $owner['department_id'] : null,
            'status'        => $status,
        ]);

        $action = $fromUser === null ? 'assign' : 'transfer';
        ActivityLog::customerLog($customerId, $action, [
            'from_user'   => $fromUser,
            'to_user'     => $toUserId,
            'from_status' => $customer['status'],
            'to_status'   => $status,
            'reason'      => $reason !== '' ? $reason : null,
        ]);
        ActivityLog::operation('客户管理', $action === 'assign' ? '分配客资' : '转交客资',
            '客资 #' . $customerId . ' 分配给 ' . $owner['real_name'], 'customer', $customerId);
    }

    /**
     * 回收客资至公海池
     */
    public static function recycle(int $customerId, string $reason = '', bool $auto = false): void
    {
        if (!$auto) {
            Acl::authorize('customer.recycle', '您没有回收客资的权限');
        }

        $customer = Customer::find($customerId);
        if (!$customer) {
            throw new \RuntimeException('客资不存在');
        }
        if ($customer['assigned_to'] === null) {
            throw new \RuntimeException('该客资已在公海池中');
        }

        $fromUser = (int) $customer['assigned_to'];
        Customer::updateById($customerId, [
            'assigned_to'   => null,
            'assigned_at'   => null,
            'department_id' => null,
            'status'        => 'pool',
        ]);

        $ownerName = User::find($fromUser)['real_name'] ?? '';
        ActivityLog::customerLog($customerId, $auto ? 'auto_recycle' : 'recycle', [
            'from_user'     => $fromUser,
            'from_status'   => $customer['status'],
            'to_status'     => 'pool',
            'operator_id'   => $auto ? null : Auth::id(),
            'operator_name' => $auto ? '系统' : null,
            'reason'        => $reason !== '' ? $reason : '超过 ' . config('business.auto_recycle_days') . ' 天未跟进自动回收（原跟进人：' . $ownerName . '）',
        ]);
    }

    /**
     * 员工领取公海客资
     */
    public static function claim(int $customerId): void
    {
        Acl::authorize('customer.claim', '您没有领取公海客资的权限');

        $user = Auth::user();
        $limit = User::claimLimit($user);
        $claimed = User::claimedToday((int) $user['id']);
        if ($claimed >= $limit) {
            throw new \RuntimeException('今日领取已达上限（' . $limit . ' 条），请明日再试');
        }

        $customer = Customer::find($customerId);
        if (!$customer) {
            throw new \RuntimeException('客资不存在');
        }
        if ($customer['assigned_to'] !== null) {
            throw new \RuntimeException('该客资已被其他同事领取');
        }

        // 乐观更新，避免并发重复领取
        $affected = Database::run(
            'UPDATE customers SET assigned_to = ?, assigned_at = ?, department_id = ?, status = ?, updated_at = ?
             WHERE id = ? AND assigned_to IS NULL',
            [
                (int) $user['id'],
                now(),
                $user['department_id'] !== null ? (int) $user['department_id'] : null,
                'following',
                now(),
                $customerId,
            ]
        )->rowCount();

        if ($affected === 0) {
            throw new \RuntimeException('该客资已被其他同事领取');
        }

        ActivityLog::customerLog($customerId, 'claim', [
            'to_user'     => (int) $user['id'],
            'from_status' => 'pool',
            'to_status'   => 'following',
            'reason'      => '员工领取公海客资',
        ]);
        ActivityLog::operation('客户管理', '领取客资', '领取客资 #' . $customerId, 'customer', $customerId);
    }

    /**
     * 状态流转
     */
    public static function changeStatus(int $customerId, string $newStatus, string $remark = ''): void
    {
        $customer = Customer::find($customerId);
        if (!$customer) {
            throw new \RuntimeException('客资不存在');
        }

        $statuses = array_keys(config('business.statuses', []));
        if (!in_array($newStatus, $statuses, true)) {
            throw new \RuntimeException('目标状态不合法');
        }

        $current = (string) $customer['status'];
        if ($current === $newStatus) {
            throw new \RuntimeException('状态未发生变化');
        }

        // 回收为公海需走回收流程
        if ($newStatus === 'pool') {
            self::recycle($customerId, $remark !== '' ? $remark : '状态流转至公海池');
            return;
        }

        $transitions = config('business.transitions', []);
        $allowed = $transitions[$current] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
            $labels = config('business.statuses', []);
            throw new \RuntimeException(sprintf(
                '不允许从「%s」直接流转到「%s」',
                $labels[$current]['label'] ?? $current,
                $labels[$newStatus]['label'] ?? $newStatus
            ));
        }

        // 成交状态需要分配权限级别的确认（主管及以上）
        if ($newStatus === 'deal' && !Acl::canAny(['customer.assign', 'report.view'])) {
            throw new \RuntimeException('您没有标记成交的权限');
        }

        Customer::updateById($customerId, ['status' => $newStatus]);

        ActivityLog::customerLog($customerId, 'status', [
            'from_status' => $current,
            'to_status'   => $newStatus,
            'to_user'     => $customer['assigned_to'] !== null ? (int) $customer['assigned_to'] : null,
            'reason'      => $remark !== '' ? $remark : '手工调整状态',
        ]);
    }

    public static function changePriority(int $customerId, string $priority): void
    {
        $priorities = array_keys(config('business.priorities', []));
        if (!in_array($priority, $priorities, true)) {
            throw new \RuntimeException('优先级取值不合法');
        }
        $customer = Customer::find($customerId);
        if (!$customer) {
            throw new \RuntimeException('客资不存在');
        }
        Customer::updateById($customerId, ['priority' => $priority]);
        ActivityLog::customerLog($customerId, 'priority', [
            'reason' => '优先级由 ' . (config('business.priorities.' . $customer['priority'] . '.label') ?? $customer['priority'])
                . ' 调整为 ' . (config('business.priorities.' . $priority . '.label') ?? $priority),
        ]);
    }

    /**
     * 新增跟进记录，并同步客户主表
     */
    public static function addFollowUp(int $customerId, array $data): int
    {
        Acl::authorize('followup.create', '您没有新增跟进记录的权限');

        $customer = Customer::find($customerId);
        if (!$customer) {
            throw new \RuntimeException('客资不存在');
        }

        $followAt = !empty($data['follow_at']) ? self::normalizeDateTime($data['follow_at']) : now();
        $statusAfter = !empty($data['status_after']) ? (string) $data['status_after'] : null;
        $nextFollowAt = !empty($data['next_follow_at']) ? self::normalizeDateTime($data['next_follow_at']) : null;

        $followId = FollowUp::insert([
            'customer_id'    => $customerId,
            'user_id'        => (int) Auth::id(),
            'follow_at'      => $followAt,
            'follow_type'    => $data['follow_type'] ?? null,
            'status_after'   => $statusAfter,
            'intent'         => $data['intent'] ?? null,
            'source'         => $data['source'] ?? null,
            'content'        => $data['content'] ?? null,
            'next_follow_at' => $nextFollowAt,
            'created_at'     => now(),
        ]);

        $update = [
            'last_follow_at' => $followAt,
            'follow_count'   => (int) $customer['follow_count'] + 1,
        ];
        if ($nextFollowAt !== null) {
            $update['next_follow_at'] = $nextFollowAt;
        }
        if (!empty($data['intent'])) {
            $update['intent'] = $data['intent'];
        }
        if ($statusAfter !== null && $statusAfter !== (string) $customer['status']) {
            $transitions = config('business.transitions', []);
            $allowed = $transitions[$customer['status']] ?? [];
            if (in_array($statusAfter, $allowed, true)) {
                $update['status'] = $statusAfter;
            }
        }

        Customer::updateById($customerId, $update);

        ActivityLog::customerLog($customerId, 'follow', [
            'from_status' => $customer['status'],
            'to_status'   => $update['status'] ?? $customer['status'],
            'to_user'     => $customer['assigned_to'] !== null ? (int) $customer['assigned_to'] : null,
            'reason'      => '新增跟进记录（' . ($data['follow_type'] ?? '跟进') . '）',
        ]);

        return $followId;
    }

    /**
     * 自动回收超期未跟进的客资
     *
     * @return array<int,string> 被回收的客资 [id => name]
     */
    public static function autoRecycle(?int $days = null, ?int $limit = 500): array
    {
        $days = $days ?? (int) config('business.auto_recycle_days', 15);
        $list = Customer::stalledList($days, $limit);
        $done = [];
        foreach ($list as $customer) {
            try {
                self::recycle((int) $customer['id'], sprintf(
                    '超过 %d 天未跟进，系统自动回收（原跟进人：%s）',
                    $days,
                    $customer['owner_name'] ?? '未知'
                ), true);
                $done[(int) $customer['id']] = $customer['name'];
            } catch (\Throwable $e) {
                // 单条失败不影响整体
                continue;
            }
        }
        return $done;
    }

    /**
     * 校验目标员工是否在可分配范围内
     */
    private static function assertAssignable(int $userId): void
    {
        $list = Acl::assignableUsers();
        if (!isset($list[$userId])) {
            throw new \RuntimeException('目标员工不在您的可分配范围内或已停用');
        }
    }

    /**
     * 规范化日期时间输入（支持 datetime-local 的 T 分隔）
     */
    public static function normalizeDateTime(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = str_replace('T', ' ', trim($value));
        $ts = strtotime($value);
        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
    }

    /**
     * 当前状态允许流转到的状态
     */
    public static function nextStatuses(string $current): array
    {
        $transitions = config('business.transitions', []);
        return $transitions[$current] ?? [];
    }
}
