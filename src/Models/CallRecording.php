<?php

namespace App\Models;

use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

/**
 * 通话录音
 *
 * App 端录音上传后统一挂在这一张表上，可按客资、员工、状态、时间筛选。
 * 归属数据范围沿用当前登录人的数据范围：全部 / 本部门 / 本人。
 */
class CallRecording extends Model
{
    protected static string $table = 'call_recordings';

    public const JOINS = 'FROM call_recordings r
        LEFT JOIN customers c ON c.id = r.customer_id
        LEFT JOIN users u ON u.id = r.user_id
        LEFT JOIN departments d ON d.id = u.department_id';

    public const JOIN_SELECT = 'r.*, c.name AS customer_name, c.phone AS customer_phone,
        c.company AS customer_company, c.status AS customer_status, c.priority AS customer_priority,
        u.real_name AS user_name, d.name AS department_name';

    public const STATUS_TONES = [
        'pending'   => 'neutral',
        'processing'=> 'info',
        'completed' => 'success',
        'failed'    => 'danger',
    ];

    public const STATUS_LABELS = [
        'pending'    => '待分析',
        'processing' => '分析中',
        'completed'  => '已完成',
        'failed'     => '失败',
    ];

    public static function buildWhere(array $filters, bool $applyScope = true): array
    {
        $where  = ['1 = 1'];
        $params = [];

        if ($applyScope && Acl::scope() !== Acl::SCOPE_ALL) {
            $user = Auth::user();
            if (Acl::scope() === Acl::SCOPE_DEPT && (int) ($user['department_id'] ?? 0) > 0) {
                $where[]  = 'u.department_id = ?';
                $params[] = (int) $user['department_id'];
            } else {
                $where[]  = 'r.user_id = ?';
                $params[] = (int) Auth::id();
            }
        }

        if (!empty($filters['keyword'])) {
            $kw = '%' . $filters['keyword'] . '%';
            $where[] = '(c.name LIKE ? OR c.company LIKE ? OR c.phone LIKE ? OR r.phone LIKE ? OR r.transcript LIKE ? OR r.analysis LIKE ?)';
            array_push($params, $kw, $kw, $kw, $kw, $kw, $kw);
        }
        if (!empty($filters['customer_id'])) {
            $where[]  = 'r.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        if (!empty($filters['user_id'])) {
            $where[]  = 'r.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'r.status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['direction'])) {
            $where[]  = 'r.direction = ?';
            $params[] = (string) $filters['direction'];
        }
        if (!empty($filters['date_from'])) {
            $where[]  = 'r.call_time >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[]  = 'r.call_time <= ?';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        return [implode(' AND ', $where), $params];
    }

    public static function paginate(array $filters, int $page, int $perPage, bool $applyScope = true): array
    {
        [$whereSql, $params] = self::buildWhere($filters, $applyScope);

        $total = (int) Database::value('SELECT COUNT(*) ' . self::JOINS . ' WHERE ' . $whereSql, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);

        $sql = 'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . '
                WHERE ' . $whereSql . '
                ORDER BY r.call_time DESC, r.id DESC
                LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);

        return [
            'items' => Database::all($sql, $params),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    public static function findDetail(int $id): ?array
    {
        return Database::one(
            'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . ' WHERE r.id = ?',
            [$id]
        );
    }

    public static function listByCustomer(int $customerId, int $limit = 100): array
    {
        return Database::all(
            'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . '
             WHERE r.customer_id = ?
             ORDER BY r.call_time DESC, r.id DESC
             LIMIT ' . (int) $limit,
            [$customerId]
        );
    }

    public static function findByCallId(string $callId): ?array
    {
        if ($callId === '') {
            return null;
        }
        return Database::one('SELECT * FROM call_recordings WHERE call_id = ?', [$callId]);
    }

    /**
     * 按状态统计数量，用于列表页提示待处理录音
     */
    public static function statusCounts(array $filters = []): array
    {
        [$whereSql, $params] = self::buildWhere($filters);
        $rows = Database::all(
            'SELECT r.status AS grp, COUNT(*) AS total ' . self::JOINS . '
             WHERE ' . $whereSql . '
             GROUP BY r.status',
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['grp']] = (int) $row['total'];
        }
        return $out;
    }

    public static function statusBadge(?string $status): string
    {
        $label = self::STATUS_LABELS[$status] ?? ($status ?: '未知');
        $tone  = self::STATUS_TONES[$status] ?? 'neutral';
        return '<span class="kit-badge kit-badge-' . e($tone) . '">' . e($label) . '</span>';
    }

    /**
     * 电销通话统计看板（总通次、总时长、有效通话、呼入/呼出、敏感词命中、按员工排行）
     *
     * @return array{total_calls:int,total_duration:int,valid_calls:int,valid_rate:float,inbound:int,outbound:int,qc_alerts:int,valid_seconds:int,by_user:array}
     */
    public static function callStats(array $filters = [], ?int $validSeconds = null): array
    {
        $validSeconds = $validSeconds ?? max(10, (int) config('business.valid_call_seconds', 30));
        [$whereSql, $params] = self::buildWhere($filters);

        $rows = Database::all(
            'SELECT r.user_id, u.real_name AS user_name, r.direction, r.duration, r.analysis '
            . self::JOINS . ' WHERE ' . $whereSql,
            $params
        );

        $totalCalls = 0;
        $totalDuration = 0;
        $validCalls = 0;
        $inbound = 0;
        $outbound = 0;
        $qcAlerts = 0;
        $byUser = [];

        foreach ($rows as $row) {
            $dur = max(0, (int) $row['duration']);
            $isValid = $dur >= $validSeconds;
            $totalCalls++;
            $totalDuration += $dur;
            if ($isValid) {
                $validCalls++;
            }
            if (($row['direction'] ?? '') === 'inbound') {
                $inbound++;
            } else {
                $outbound++;
            }
            $hasQcAlert = false;
            if (!empty($row['analysis'])) {
                $dec = json_decode((string) $row['analysis'], true);
                if (!empty($dec['qc']['sensitive_hits'])) {
                    $qcAlerts++;
                    $hasQcAlert = true;
                }
            }

            $uid = (int) ($row['user_id'] ?? 0);
            if (!isset($byUser[$uid])) {
                $byUser[$uid] = [
                    'user_id'        => $uid,
                    'user_name'      => $row['user_name'] ?: ('#' . $uid),
                    'calls'          => 0,
                    'valid_calls'    => 0,
                    'total_duration' => 0,
                    'qc_alerts'      => 0,
                ];
            }
            $byUser[$uid]['calls']++;
            $byUser[$uid]['total_duration'] += $dur;
            if ($isValid) {
                $byUser[$uid]['valid_calls']++;
            }
            if ($hasQcAlert) {
                $byUser[$uid]['qc_alerts']++;
            }
        }

        $userList = array_values($byUser);
        foreach ($userList as &$u) {
            $u['valid_rate']   = $u['calls'] > 0 ? round($u['valid_calls'] / $u['calls'] * 100, 1) : 0.0;
            $u['avg_duration'] = $u['calls'] > 0 ? (int) round($u['total_duration'] / $u['calls']) : 0;
        }
        unset($u);
        usort($userList, static fn($a, $b) => $b['calls'] <=> $a['calls']);

        return [
            'total_calls'    => $totalCalls,
            'total_duration' => $totalDuration,
            'valid_calls'    => $validCalls,
            'valid_rate'     => $totalCalls > 0 ? round($validCalls / $totalCalls * 100, 1) : 0.0,
            'inbound'        => $inbound,
            'outbound'       => $outbound,
            'qc_alerts'      => $qcAlerts,
            'valid_seconds'  => $validSeconds,
            'by_user'        => $userList,
        ];
    }
}
