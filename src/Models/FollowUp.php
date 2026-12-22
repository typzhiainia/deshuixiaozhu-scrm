<?php

namespace App\Models;

use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

/**
 * 客户跟进记录
 */
class FollowUp extends Model
{
    protected static string $table = 'followups';
    protected static array $timestampColumns = ['created_at'];

    public const JOINS = 'FROM followups f
        INNER JOIN customers c ON c.id = f.customer_id
        LEFT JOIN users u ON u.id = f.user_id
        LEFT JOIN departments d ON d.id = u.department_id';

    public const JOIN_SELECT = 'f.*, c.name AS customer_name, c.company AS customer_company,
        c.status AS customer_status, c.priority AS customer_priority,
        u.real_name AS user_name, d.name AS department_name';

    public static function buildWhere(array $filters, bool $applyScope = true): array
    {
        $where  = ['1 = 1'];
        $params = [];

        if ($applyScope && Acl::scope() !== Acl::SCOPE_ALL) {
            [$scopeSql, $scopeParams] = Acl::customerScope('c');
            if ($scopeSql !== '') {
                $where[] = $scopeSql;
                $params  = array_merge($params, $scopeParams);
            }
        }

        if (!empty($filters['customer_id'])) {
            $where[]  = 'f.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        // 跟进人：这条跟进记录是谁写的，用于跟进记录列表按人筛选
        if (!empty($filters['user_id'])) {
            $where[]  = 'f.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        // 客资负责人：报表里的「跟进人」筛选的是客资归属人，
        // 必须与客资统计口径一致，否则负责人跨部门代跟时数字会对不上
        if (!empty($filters['owner_id'])) {
            $where[]  = 'c.assigned_to = ?';
            $params[] = (int) $filters['owner_id'];
        }
        // 部门：统一取「客资归属部门」。
        // 早前这里取的是跟进人所属部门（u.department_id），与客资统计用的
        // c.department_id 不是同一个口径，同一次部门筛选下客资数与跟进数会错位。
        if (!empty($filters['department_id'])) {
            $where[]  = 'c.department_id = ?';
            $params[] = (int) $filters['department_id'];
        }
        if (!empty($filters['follow_type'])) {
            $where[]  = 'f.follow_type = ?';
            $params[] = $filters['follow_type'];
        }
        if (!empty($filters['status_after'])) {
            $where[]  = 'f.status_after = ?';
            $params[] = $filters['status_after'];
        }
        if (!empty($filters['intent'])) {
            $where[]  = 'f.intent = ?';
            $params[] = $filters['intent'];
        }
        if (!empty($filters['source'])) {
            $where[]  = 'f.source = ?';
            $params[] = $filters['source'];
        }
        if (!empty($filters['keyword'])) {
            $kw = '%' . $filters['keyword'] . '%';
            $where[] = '(c.name LIKE ? OR c.company LIKE ? OR c.phone LIKE ? OR f.content LIKE ?)';
            array_push($params, $kw, $kw, $kw, $kw);
        }
        if (!empty($filters['date_from'])) {
            $where[]  = 'f.follow_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[]  = 'f.follow_at <= ?';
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
                ORDER BY f.follow_at DESC, f.id DESC
                LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);

        return [
            'items' => Database::all($sql, $params),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    public static function listByCustomer(int $customerId, int $limit = 100): array
    {
        return Database::all(
            'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . '
             WHERE f.customer_id = ?
             ORDER BY f.follow_at DESC, f.id DESC
             LIMIT ' . (int) $limit,
            [$customerId]
        );
    }

    public static function recent(int $limit = 8, bool $applyScope = true): array
    {
        return self::paginate([], 1, $limit, $applyScope)['items'];
    }

    /**
     * 按字段分组统计
     */
    public static function groupCount(string $column, array $filters = []): array
    {
        $allowed = ['follow_type', 'status_after', 'intent', 'source', 'user_id'];
        if (!in_array($column, $allowed, true)) {
            throw new \InvalidArgumentException('不支持的分组字段: ' . $column);
        }
        [$whereSql, $params] = self::buildWhere($filters);
        return Database::all(
            'SELECT f.' . $column . ' AS grp, COUNT(*) AS total ' . self::JOINS . '
             WHERE ' . $whereSql . '
             GROUP BY f.' . $column . ' ORDER BY total DESC',
            $params
        );
    }

    public static function countInRange(array $filters = []): int
    {
        [$whereSql, $params] = self::buildWhere($filters);
        return (int) Database::value('SELECT COUNT(*) ' . self::JOINS . ' WHERE ' . $whereSql, $params, 0);
    }

    public static function deleteByCustomer(int $customerId): int
    {
        return Database::delete('followups', 'customer_id = ?', [$customerId]);
    }

    /**
     * 当前登录用户今日跟进条数
     */
    public static function todayCount(): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM followups WHERE user_id = ? AND follow_at >= ?',
            [(int) Auth::id(), today() . ' 00:00:00'],
            0
        );
    }
}
