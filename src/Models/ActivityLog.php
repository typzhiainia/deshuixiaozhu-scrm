<?php

namespace App\Models;

use App\Support\Auth;
use App\Support\Database;

/**
 * 客资流转日志 + 系统操作日志
 */
class ActivityLog extends Model
{
    protected static string $table = 'operation_logs';
    protected static array $timestampColumns = ['created_at'];

    /**
     * 流转动作名称
     */
    public static function actionLabels(): array
    {
        return [
            'create'   => '录入客资',
            'import'   => '批量导入',
            'assign'   => '分配客资',
            'transfer' => '转交客资',
            'recycle'  => '回收客资',
            'claim'    => '领取客资',
            'status'   => '状态流转',
            'priority' => '调整优先级',
            'update'   => '编辑资料',
            'follow'   => '新增跟进',
            'delete'   => '删除客资',
            'auto_recycle' => '系统自动回收',
        ];
    }

    public static function actionLabel(string $action): string
    {
        return self::actionLabels()[$action] ?? $action;
    }

    /**
     * 写入客资流转日志
     */
    public static function customerLog(int $customerId, string $action, array $extra = []): void
    {
        $user = Auth::user();
        Database::insert('customer_logs', [
            'customer_id'   => $customerId,
            'action'        => $action,
            'from_user'     => $extra['from_user'] ?? null,
            'to_user'       => $extra['to_user'] ?? null,
            'from_status'   => $extra['from_status'] ?? null,
            'to_status'     => $extra['to_status'] ?? null,
            'operator_id'   => $extra['operator_id'] ?? ($user['id'] ?? null),
            'operator_name' => $extra['operator_name'] ?? ($user['real_name'] ?? '系统'),
            'reason'        => $extra['reason'] ?? null,
            'created_at'    => now(),
        ]);
    }

    public static function customerLogs(int $customerId, int $limit = 100): array
    {
        return Database::all(
            'SELECT cl.*, fu.real_name AS from_user_name, tu.real_name AS to_user_name
             FROM customer_logs cl
             LEFT JOIN users fu ON fu.id = cl.from_user
             LEFT JOIN users tu ON tu.id = cl.to_user
             WHERE cl.customer_id = ?
             ORDER BY cl.id DESC
             LIMIT ' . (int) $limit,
            [$customerId]
        );
    }

    public static function logsByAction(string $action, string $from, string $to): array
    {
        return Database::all(
            'SELECT cl.*, c.name AS customer_name
             FROM customer_logs cl
             LEFT JOIN customers c ON c.id = cl.customer_id
             WHERE cl.action = ? AND cl.created_at >= ? AND cl.created_at <= ?
             ORDER BY cl.id DESC',
            [$action, $from . ' 00:00:00', $to . ' 23:59:59']
        );
    }

    /**
     * 写入系统操作日志
     */
    public static function operation(string $module, string $action, string $detail = '', ?string $targetType = null, ?int $targetId = null): void
    {
        $user = Auth::user();
        Database::insert('operation_logs', [
            'user_id'     => $user['id'] ?? null,
            'username'    => $user['username'] ?? 'system',
            'module'      => $module,
            'action'      => $action,
            'target_type' => $targetType,
            'target_id'   => $targetId,
            'detail'      => $detail,
            'ip'          => $_SERVER['REMOTE_ADDR'] ?? null,
            'created_at'  => now(),
        ]);
    }

    public static function paginateOperations(array $filters, int $page, int $perPage): array
    {
        $where  = ['1 = 1'];
        $params = [];

        if (!empty($filters['keyword'])) {
            $kw = '%' . $filters['keyword'] . '%';
            $where[] = '(username LIKE ? OR detail LIKE ?)';
            array_push($params, $kw, $kw);
        }
        if (!empty($filters['module'])) {
            $where[]  = 'module = ?';
            $params[] = $filters['module'];
        }
        if (!empty($filters['user_id'])) {
            $where[]  = 'user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['date_from'])) {
            $where[]  = 'created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[]  = 'created_at <= ?';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) FROM operation_logs WHERE ' . $whereSql, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);

        $items = Database::all(
            'SELECT * FROM operation_logs WHERE ' . $whereSql . '
             ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage),
            $params
        );

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function modules(): array
    {
        $rows = Database::all('SELECT DISTINCT module FROM operation_logs ORDER BY module');
        return array_values(array_filter(array_map(static function ($row) {
            return $row['module'];
        }, $rows)));
    }
}
