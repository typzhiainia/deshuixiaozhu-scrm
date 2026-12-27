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

        $dealAmount = isset($data['deal_amount']) && $data['deal_amount'] !== null && $data['deal_amount'] !== ''
            ? round((float) $data['deal_amount'], 2)
            : null;
        if ($status !== 'deal') {
            $dealAmount = null;   // 只有成交客资才记录金额
        }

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
            'deal_amount'    => $dealAmount,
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
     * 合并重复客户：把 $secondaryId 的跟进 / 日志 / 录音并入 $primaryId 后删除之
     */
    public static function merge(int $primaryId, int $secondaryId): void
    {
        Acl::authorize('customer.merge', '您没有合并客户的权限');
        if ($primaryId === $secondaryId) {
            throw new \RuntimeException('不能把客户合并到自身');
        }

        Database::transaction(function () use ($primaryId, $secondaryId) {
            $p = Customer::find($primaryId);
            $s = Customer::find($secondaryId);
            if (!$p || !$s) {
                throw new \RuntimeException('客资不存在或已被合并');
            }
            if (!Acl::canAccessCustomer($p) || !Acl::canAccessCustomer($s)) {
                throw new \RuntimeException('客资不在您的数据权限范围内');
            }
            if (!Acl::canEditCustomer($p) || !Acl::canEditCustomer($s)) {
                throw new \RuntimeException('您没有编辑所选客资的权限');
            }

            $deleted = Database::delete('customers', 'id = ?', [$secondaryId]);
            if ($deleted !== 1) {
                throw new \RuntimeException('被合并客资已被其他操作处理，请刷新重试');
            }

            Database::run('UPDATE followups SET customer_id = ? WHERE customer_id = ?', [$primaryId, $secondaryId]);
            Database::run('UPDATE customer_logs SET customer_id = ? WHERE customer_id = ?', [$primaryId, $secondaryId]);
            Database::run('UPDATE call_recordings SET customer_id = ? WHERE customer_id = ?', [$primaryId, $secondaryId]);
            \App\Models\CustomField::mergeValues($primaryId, $secondaryId);

            $upd = [];
            foreach (['contact', 'phone', 'wechat', 'email', 'company', 'industry', 'region', 'source', 'intent', 'phone_province', 'phone_city'] as $f) {
                if (($p[$f] === null || $p[$f] === '') && !empty($s[$f])) {
                    $upd[$f] = $s[$f];
                }
            }
            if (($p['deal_amount'] === null || (float) $p['deal_amount'] <= 0) && !empty($s['deal_amount'])) {
                $upd['deal_amount'] = $s['deal_amount'];
                if (($s['status'] ?? '') === 'deal' && ($p['status'] ?? '') !== 'deal') {
                    $upd['status'] = 'deal';
                }
            }
            $tags = Customer::normalizeTags(implode(',', array_merge(Customer::tagList($p['tags'] ?? ''), Customer::tagList($s['tags'] ?? ''))));
            if ($tags !== ($p['tags'] ?? null)) {
                $upd['tags'] = $tags;
            }
            $mergeNotes = [];
            $primaryPhone = trim((string) ($p['phone'] ?? ''));
            $secondaryPhone = trim((string) ($s['phone'] ?? ''));
            if ($primaryPhone !== '' && $secondaryPhone !== '' && $primaryPhone !== $secondaryPhone) {
                // 主客户已有手机号时，把从客户手机号记入备注，避免合并后丢失
                $mergeNotes[] = '原手机号：' . $secondaryPhone;
            }
            if (!empty($s['remark'])) {
                $mergeNotes[] = (string) $s['remark'];
            }
            if ($mergeNotes) {
                $upd['remark'] = trim(($p['remark'] ?? '') . "\n[合并自 #" . $secondaryId . '] ' . implode('；', $mergeNotes));
            }

            // 根据真实跟进记录与历史计数取较大值，避免并发丢计数
            $realCount = (int) Database::value('SELECT COUNT(*) FROM followups WHERE customer_id = ?', [$primaryId], 0);
            $upd['follow_count'] = max($realCount, (int) $p['follow_count'] + (int) $s['follow_count']);
            $last = array_filter([$p['last_follow_at'], $s['last_follow_at']]);
            $realLast = Database::value('SELECT MAX(follow_at) FROM followups WHERE customer_id = ?', [$primaryId]);
            if ($realLast) {
                $last[] = (string) $realLast;
            }
            $upd['last_follow_at'] = $last ? max($last) : null;
            $next = array_filter([$p['next_follow_at'], $s['next_follow_at']]);
            $upd['next_follow_at'] = $next ? min($next) : null;
            Customer::updateById($primaryId, $upd);

            ActivityLog::customerLog($primaryId, 'update', ['reason' => '合并重复客户 #' . $secondaryId . '（' . $s['name'] . '）']);
            ActivityLog::operation('客户管理', '合并客户', '客资 #' . $secondaryId . ' 合并入 #' . $primaryId, 'customer', $primaryId);
        });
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
        if (!Acl::canAccessCustomer($customer)) {
            throw new \RuntimeException('该客资不在您的数据权限范围内');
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
        if (!$auto && !Acl::canAccessCustomer($customer)) {
            throw new \RuntimeException('该客资不在您的数据权限范围内');
        }
        if ($customer['assigned_to'] === null) {
            throw new \RuntimeException('该客资已在公海池中');
        }

        $fromUser = (int) $customer['assigned_to'];
        $affected = Database::run(
            "UPDATE customers SET assigned_to = NULL, assigned_at = NULL, department_id = NULL, status = 'pool', deal_amount = NULL, updated_at = ?
             WHERE id = ? AND assigned_to = ?",
            [now(), $customerId, $fromUser]
        )->rowCount();
        if ($affected === 0) {
            throw new \RuntimeException('该客资归属已变更，请刷新重试');
        }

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
        $uid = (int) $user['id'];
        $limit = User::claimLimit($user);

        Database::transaction(function () use ($customerId, $user, $uid, $limit): void {
            $claimed = User::claimedToday($uid);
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
                    $uid,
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
                'to_user'     => $uid,
                'from_status' => 'pool',
                'to_status'   => 'following',
                'reason'      => '员工领取公海客资',
            ]);
            ActivityLog::operation('客户管理', '领取客资', '领取客资 #' . $customerId, 'customer', $customerId);
        });
    }

    /**
     * 状态流转
     *
     * $dealAmount：流转到「已成交」时可同时登记成交金额（单位：元）。
     */
    public static function changeStatus(int $customerId, string $newStatus, string $remark = '', $dealAmount = null): void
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

        $update = ['status' => $newStatus];
        if ($newStatus === 'deal') {
            if ($dealAmount !== null && $dealAmount !== '') {
                if (!is_numeric($dealAmount) || (float) $dealAmount < 0) {
                    throw new \RuntimeException('成交金额必须是不小于 0 的数字');
                }
                $update['deal_amount'] = round((float) $dealAmount, 2);
            }
        } else {
            // 离开成交状态时清除金额，避免报表出现「未成交却有金额」的脏数据
            $update['deal_amount'] = null;
        }

        Customer::updateById($customerId, $update);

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
        if (!Acl::canAccessCustomer($customer)) {
            throw new \RuntimeException('该客资不在您的数据权限范围内');
        }

        $followAt = !empty($data['follow_at']) ? self::normalizeDateTime($data['follow_at']) : now();
        $statusAfter = !empty($data['status_after']) ? (string) $data['status_after'] : null;
        $nextFollowAt = !empty($data['next_follow_at']) ? self::normalizeDateTime($data['next_follow_at']) : null;

        $applyStatus = null;
        if ($statusAfter !== null && $statusAfter !== (string) $customer['status']) {
            $transitions = config('business.transitions', []);
            $allowed = $transitions[$customer['status']] ?? [];
            if (in_array($statusAfter, $allowed, true)) {
                if ($statusAfter === 'deal' && !Acl::canAny(['customer.assign', 'report.view'])) {
                    throw new \RuntimeException('您没有标记成交的权限');
                }
                if ($statusAfter === 'pool' && !Acl::can('customer.recycle')) {
                    throw new \RuntimeException('您没有回收客资的权限');
                }
                $applyStatus = $statusAfter;
            }
        }

        $followId = FollowUp::insert([
            'customer_id'    => $customerId,
            'user_id'        => (int) Auth::id(),
            'follow_at'      => $followAt,
            'follow_type'    => $data['follow_type'] ?? null,
            'status_after'   => $applyStatus ?? ($statusAfter === (string) $customer['status'] ? $statusAfter : null),
            'intent'         => $data['intent'] ?? null,
            'source'         => $data['source'] ?? null,
            'content'        => $data['content'] ?? null,
            'next_follow_at' => $nextFollowAt,
            'created_at'     => now(),
        ]);

        // 补录历史跟进时不能让最近跟进时间倒退，否则会误触发超期回收
        $prevLast = $customer['last_follow_at'] ?? null;
        $update = [
            'last_follow_at' => ($prevLast !== null && strcmp((string) $prevLast, $followAt) > 0) ? (string) $prevLast : $followAt,
            'follow_count'   => (int) $customer['follow_count'] + 1,
        ];
        if ($nextFollowAt !== null) {
            $update['next_follow_at'] = $nextFollowAt;
        }
        if (!empty($data['intent'])) {
            $update['intent'] = $data['intent'];
        }
        if ($applyStatus !== null) {
            $update['status'] = $applyStatus;
            if ($applyStatus === 'pool') {
                $update['assigned_to']   = null;
                $update['assigned_at']   = null;
                $update['department_id'] = null;
                $update['deal_amount']   = null;
            } elseif ($applyStatus !== 'deal' && (string) $customer['status'] === 'deal') {
                $update['deal_amount'] = null;
            }
        }

        Customer::updateById($customerId, $update);

        ActivityLog::customerLog($customerId, 'follow', [
            'from_status' => $customer['status'],
            'to_status'   => $update['status'] ?? $customer['status'],
            'to_user'     => array_key_exists('assigned_to', $update)
                ? $update['assigned_to']
                : ($customer['assigned_to'] !== null ? (int) $customer['assigned_to'] : null),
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
        $done = [];

        // 1. 新线索超时未首呼回收（first_follow_minutes > 0 时生效）
        $firstMin = (int) config('business.first_follow_minutes', 0);
        if ($firstMin > 0) {
            $cutoff = date('Y-m-d H:i:s', time() - $firstMin * 60);
            $skip = (array) config('business.recycle_skip_statuses', []);
            $where = 'c.assigned_to IS NOT NULL AND c.follow_count = 0 AND c.assigned_at IS NOT NULL AND c.assigned_at <= ?';
            $params = [$cutoff];
            if ($skip) {
                $where .= ' AND c.status NOT IN (' . implode(', ', array_fill(0, count($skip), '?')) . ')';
                $params = array_merge($params, $skip);
            }
            $overdueNew = Database::all(
                'SELECT c.id, c.name, u.real_name AS owner_name FROM customers c
                 LEFT JOIN users u ON u.id = c.assigned_to
                 WHERE ' . $where . ' ORDER BY c.assigned_at ASC LIMIT ' . (int) $limit,
                $params
            );
            foreach ($overdueNew as $customer) {
                try {
                    self::recycle((int) $customer['id'], sprintf(
                        '新线索超过 %d 分钟未首呼，系统自动回收（原跟进人：%s）',
                        $firstMin,
                        $customer['owner_name'] ?? '未知'
                    ), true);
                    $done[(int) $customer['id']] = $customer['name'];
                } catch (\Throwable $e) {
                    continue;
                }
            }
        }

        // 2. 长期未跟进自动回收
        $days = $days ?? (int) config('business.auto_recycle_days', 15);
        $list = Customer::stalledList($days, $limit, false);
        foreach ($list as $customer) {
            if (isset($done[(int) $customer['id']])) {
                continue;
            }
            try {
                self::recycle((int) $customer['id'], sprintf(
                    '超过 %d 天未跟进，系统自动回收（原跟进人：%s）',
                    $days,
                    $customer['owner_name'] ?? '未知'
                ), true);
                $done[(int) $customer['id']] = $customer['name'];
            } catch (\Throwable $e) {
                continue;
            }
        }

        if ($done) {
            \App\Support\Notifier::send('公海自动回收通知', '本次共自动回收 ' . count($done) . ' 条客资至公海池。');
        }
        return $done;
    }

    /**
     * 线索自动分配（支持 round_robin 轮询 / least_load 最少负载 / region 地区匹配）
     * 返回被分配的员工 ID，未启用或无候选人返回 null。
     */
    public static function autoAssign(int $customerId): ?int
    {
        $mode = (string) config('business.auto_assign_mode', 'off');
        if (!in_array($mode, ['round_robin', 'least_load', 'region'], true)) {
            return null;
        }

        $customer = Customer::find($customerId);
        if (!$customer || $customer['assigned_to'] !== null) {
            return null;
        }

        $poolRaw = trim((string) config('business.auto_assign_users', ''));
        if ($poolRaw !== '') {
            $ids = array_values(array_filter(array_map('intval', explode(',', $poolRaw)), static fn($v) => $v > 0));
            if (!$ids) {
                return null;
            }
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $candidates = Database::all("SELECT id, real_name, department_id FROM users WHERE status = 1 AND id IN ({$ph}) ORDER BY id ASC", $ids);
        } else {
            $candidates = Database::all('SELECT id, real_name, department_id FROM users WHERE status = 1 ORDER BY id ASC');
        }
        if (!$candidates) {
            return null;
        }

        $target = null;
        if ($mode === 'least_load') {
            $bestLoad = PHP_INT_MAX;
            foreach ($candidates as $u) {
                $load = (int) Database::value(
                    "SELECT COUNT(*) FROM customers WHERE assigned_to = ? AND status NOT IN ('deal','invalid','pool')",
                    [(int) $u['id']],
                    0
                );
                if ($load < $bestLoad) {
                    $bestLoad = $load;
                    $target = $u;
                }
            }
        } elseif ($mode === 'region' && (!empty($customer['phone_province']) || !empty($customer['region']))) {
            $areaKey = (string) ($customer['phone_province'] ?: $customer['region']);
            foreach ($candidates as $u) {
                if (!empty($u['department_id'])) {
                    $deptName = (string) Database::value('SELECT name FROM departments WHERE id = ?', [(int) $u['department_id']], '');
                    if ($deptName !== '' && (str_contains($deptName, $areaKey) || str_contains($areaKey, $deptName))) {
                        $target = $u;
                        break;
                    }
                }
            }
            if (!$target) {
                $target = self::pickRoundRobin($candidates);
            }
        } else {
            $target = self::pickRoundRobin($candidates);
        }

        if (!$target) {
            return null;
        }

        $uid = (int) $target['id'];
        $status = in_array((string) $customer['status'], ['pool', 'new'], true) ? 'following' : (string) $customer['status'];
        Customer::updateById($customerId, [
            'assigned_to'   => $uid,
            'assigned_at'   => now(),
            'department_id' => $target['department_id'] !== null ? (int) $target['department_id'] : null,
            'status'        => $status,
        ]);
        ActivityLog::customerLog($customerId, 'assign', [
            'from_user'     => null,
            'to_user'       => $uid,
            'from_status'   => $customer['status'],
            'to_status'     => $status,
            'operator_id'   => null,
            'operator_name' => '系统自动分配',
            'reason'        => '按规则自动分配（' . $mode . '）',
        ]);
        return $uid;
    }

    private static function pickRoundRobin(array $candidates): array
    {
        $lastId = (int) (\App\Support\Setting::get('auto_assign_last_uid', '0') ?? 0);
        $picked = $candidates[0];
        foreach ($candidates as $u) {
            if ((int) $u['id'] > $lastId) {
                $picked = $u;
                break;
            }
        }
        \App\Support\Setting::set('auto_assign_last_uid', (string) $picked['id']);
        return $picked;
    }

    /**
     * 批量操作：分配 / 回收 / 改状态 / 改优先级
     *
     * 逐条独立执行，单条失败不影响其余；权限与数据范围逐条校验。
     *
     * @param array<int,int> $ids
     * @param array{assigned_to?:int,status?:string,priority?:string,reason?:string,deal_amount?:mixed} $options
     * @return array{success:int, failed:int, failures:array<int,string>} failures: [客资ID => 原因]
     */
    public static function batch(string $action, array $ids, array $options = []): array
    {
        $allowed = ['assign', 'recycle', 'status', 'priority'];
        if (!in_array($action, $allowed, true)) {
            throw new \RuntimeException('未知的批量操作类型');
        }
        if (count($ids) > 200) {
            throw new \RuntimeException('单次批量最多操作 200 条客资');
        }

        // 操作级别的权限前置校验，避免逐条抛出相同错误
        $permMap = [
            'assign'   => 'customer.assign',
            'recycle'  => 'customer.recycle',
            'status'   => null,   // 成交等特殊状态在 changeStatus 内校验
            'priority' => null,
        ];
        if ($permMap[$action] !== null && !Acl::can($permMap[$action])) {
            throw new \RuntimeException('您没有执行该批量操作的权限');
        }

        if ($action === 'status') {
            $status = (string) ($options['status'] ?? '');
            if (!in_array($status, array_keys(config('business.statuses', [])), true)) {
                throw new \RuntimeException('目标状态不合法');
            }
        }
        if ($action === 'priority') {
            $priority = (string) ($options['priority'] ?? '');
            if (!in_array($priority, array_keys(config('business.priorities', [])), true)) {
                throw new \RuntimeException('优先级取值不合法');
            }
        }

        $success = 0;
        $failed  = 0;
        $failures = [];

        foreach ($ids as $id) {
            $id = (int) $id;
            $customer = Customer::findDetail($id);
            if (!$customer || !Acl::canAccessCustomer($customer)) {
                $failed++;
                $failures[$id] = '客资不存在或不在您的数据范围内';
                continue;
            }
            try {
                switch ($action) {
                    case 'assign':
                        self::assign($id, (int) $options['assigned_to'], (string) ($options['reason'] ?? '批量分配'));
                        break;
                    case 'recycle':
                        self::recycle($id, (string) ($options['reason'] ?? '批量回收至公海池'));
                        break;
                    case 'status':
                        self::changeStatus($id, (string) $options['status'], (string) ($options['reason'] ?? '批量调整状态'), $options['deal_amount'] ?? null);
                        break;
                    case 'priority':
                        self::changePriority($id, (string) $options['priority']);
                        break;
                }
                $success++;
            } catch (\RuntimeException $e) {
                $failed++;
                $failures[$id] = $e->getMessage();
            }
        }

        return ['success' => $success, 'failed' => $failed, 'failures' => $failures];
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
