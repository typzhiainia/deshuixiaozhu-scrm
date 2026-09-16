<?php

namespace App\Models;

use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

class Customer extends Model
{
    protected static string $table = 'customers';

    public const JOIN_SELECT = 'c.*, u.real_name AS owner_name, d.name AS department_name,
        cu.real_name AS creator_name';

    public const JOINS = 'FROM customers c
        LEFT JOIN users u ON u.id = c.assigned_to
        LEFT JOIN departments d ON d.id = c.department_id
        LEFT JOIN users cu ON cu.id = c.created_by';

    /**
     * 组装查询条件
     *
     * @return array{0:string,1:array}
     */
    public static function buildWhere(array $filters, bool $applyScope = true): array
    {
        $where  = ['1 = 1'];
        $params = [];

        $scopeMode = $filters['scope'] ?? 'default';

        if ($applyScope && $scopeMode !== 'pool') {
            [$scopeSql, $scopeParams] = Acl::customerScope('c');
            if ($scopeSql !== '') {
                $where[] = $scopeSql;
                $params  = array_merge($params, $scopeParams);
            }
        }

        if ($scopeMode === 'pool') {
            $where[] = 'c.assigned_to IS NULL';
        } elseif ($scopeMode === 'mine') {
            $where[]  = 'c.assigned_to = ?';
            $params[] = (int) Auth::id();
        } elseif ($scopeMode === 'stalled') {
            // 长期未跟进（含从未跟进）
            $days = (int) ($filters['stalled_days'] ?? config('business.auto_recycle_days', 15));
            $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
            $where[]  = 'c.assigned_to IS NOT NULL AND (c.last_follow_at IS NULL AND c.assigned_at <= ? OR c.last_follow_at <= ?)';
            $params[] = $cutoff;
            $params[] = $cutoff;
        }

        if (!empty($filters['keyword'])) {
            $kw = '%' . $filters['keyword'] . '%';
            $where[] = '(c.name LIKE ? OR c.contact LIKE ? OR c.phone LIKE ? OR c.company LIKE ? OR c.wechat LIKE ?)';
            array_push($params, $kw, $kw, $kw, $kw, $kw);
        }
        if (!empty($filters['status'])) {
            if (is_array($filters['status'])) {
                $placeholders = implode(', ', array_fill(0, count($filters['status']), '?'));
                $where[] = 'c.status IN (' . $placeholders . ')';
                foreach ($filters['status'] as $status) {
                    $params[] = $status;
                }
            } else {
                $where[]  = 'c.status = ?';
                $params[] = $filters['status'];
            }
        }
        if (!empty($filters['priority'])) {
            $where[]  = 'c.priority = ?';
            $params[] = $filters['priority'];
        }
        if (!empty($filters['source'])) {
            $where[]  = 'c.source = ?';
            $params[] = $filters['source'];
        }
        if (!empty($filters['intent'])) {
            $where[]  = 'c.intent = ?';
            $params[] = $filters['intent'];
        }
        if (!empty($filters['industry'])) {
            $where[]  = 'c.industry = ?';
            $params[] = $filters['industry'];
        }
        if (!empty($filters['region'])) {
            $where[]  = 'c.region = ?';
            $params[] = $filters['region'];
        }
        if (!empty($filters['assigned_to'])) {
            if ($filters['assigned_to'] === 'none') {
                $where[] = 'c.assigned_to IS NULL';
            } else {
                $where[]  = 'c.assigned_to = ?';
                $params[] = (int) $filters['assigned_to'];
            }
        }
        if (!empty($filters['department_id'])) {
            $where[]  = 'c.department_id = ?';
            $params[] = (int) $filters['department_id'];
        }
        if (!empty($filters['created_from'])) {
            $where[]  = 'c.created_at >= ?';
            $params[] = $filters['created_from'] . ' 00:00:00';
        }
        if (!empty($filters['created_to'])) {
            $where[]  = 'c.created_at <= ?';
            $params[] = $filters['created_to'] . ' 23:59:59';
        }
        if (!empty($filters['follow_from'])) {
            $where[]  = 'c.last_follow_at >= ?';
            $params[] = $filters['follow_from'] . ' 00:00:00';
        }
        if (!empty($filters['follow_to'])) {
            $where[]  = 'c.last_follow_at <= ?';
            $params[] = $filters['follow_to'] . ' 23:59:59';
        }
        if (!empty($filters['next_from'])) {
            $where[]  = 'c.next_follow_at >= ?';
            $params[] = $filters['next_from'] . ' 00:00:00';
        }
        if (!empty($filters['next_to'])) {
            $where[]  = 'c.next_follow_at <= ?';
            $params[] = $filters['next_to'] . ' 23:59:59';
        }
        if (!empty($filters['ids'])) {
            $ids = array_map('intval', (array) $filters['ids']);
            $where[] = 'c.id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
            $params  = array_merge($params, $ids);
        }

        return [implode(' AND ', $where), $params];
    }

    public static function orderBy(string $sort): string
    {
        switch ($sort) {
            case 'created_asc':
                return 'c.created_at ASC';
            case 'updated_desc':
                return 'c.updated_at DESC';
            case 'next_asc':
                return 'CASE WHEN c.next_follow_at IS NULL THEN 1 ELSE 0 END, c.next_follow_at ASC';
            case 'priority_desc':
                return "CASE c.priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END ASC, c.id DESC";
            case 'follow_asc':
                return 'CASE WHEN c.last_follow_at IS NULL THEN 1 ELSE 0 END, c.last_follow_at ASC';
            case 'id_desc':
            default:
                return 'c.id DESC';
        }
    }

    public static function paginate(array $filters, int $page, int $perPage, bool $applyScope = true): array
    {
        [$whereSql, $params] = self::buildWhere($filters, $applyScope);

        $total = (int) Database::value(
            'SELECT COUNT(*) ' . self::JOINS . ' WHERE ' . $whereSql,
            $params,
            0
        );
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);

        $sql = 'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . '
                WHERE ' . $whereSql . '
                ORDER BY ' . self::orderBy((string) ($filters['sort'] ?? 'id_desc')) . '
                LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);

        return [
            'items' => Database::all($sql, $params),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    public static function allForExport(array $filters, bool $applyScope = true, int $limit = 5000): array
    {
        [$whereSql, $params] = self::buildWhere($filters, $applyScope);
        $sql = 'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . '
                WHERE ' . $whereSql . '
                ORDER BY ' . self::orderBy((string) ($filters['sort'] ?? 'id_desc')) . '
                LIMIT ' . (int) $limit;
        return Database::all($sql, $params);
    }

    public static function findDetail($id): ?array
    {
        return Database::one(
            'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . ' WHERE c.id = ?',
            [$id]
        );
    }

    /**
     * 各状态数量统计
     */
    public static function statusSummary(array $filters = []): array
    {
        [$whereSql, $params] = self::buildWhere($filters);
        $rows = Database::all(
            'SELECT c.status, COUNT(*) AS total ' . self::JOINS . ' WHERE ' . $whereSql . ' GROUP BY c.status',
            $params
        );
        $summary = [];
        foreach (array_keys(config('business.statuses', [])) as $status) {
            $summary[$status] = 0;
        }
        foreach ($rows as $row) {
            $summary[$row['status']] = (int) $row['total'];
        }
        return $summary;
    }

    /**
     * 按任意字段分组统计
     */
    public static function groupCount(string $column, array $filters = [], string $order = 'total DESC'): array
    {
        $allowed = ['status', 'priority', 'source', 'intent', 'assigned_to', 'department_id', 'industry', 'region'];
        if (!in_array($column, $allowed, true)) {
            throw new \InvalidArgumentException('不支持的分组字段: ' . $column);
        }
        [$whereSql, $params] = self::buildWhere($filters);
        $sql = 'SELECT c.' . $column . ' AS grp, COUNT(*) AS total ' . self::JOINS . '
                WHERE ' . $whereSql . '
                GROUP BY c.' . $column . ' ORDER BY ' . $order;
        return Database::all($sql, $params);
    }

    /**
     * 按员工维度统计业绩
     */
    public static function performanceByUser(array $filters = []): array
    {
        [$whereSql, $params] = self::buildWhere($filters);
        $whereSql .= ' AND c.assigned_to IS NOT NULL';
        return Database::all(
            'SELECT u.id AS user_id, u.real_name, d.name AS department_name,
                    COUNT(c.id) AS total,
                    SUM(CASE WHEN c.status = \'deal\' THEN 1 ELSE 0 END) AS deal_count,
                    SUM(CASE WHEN c.status = \'intent\' THEN 1 ELSE 0 END) AS intent_count,
                    SUM(CASE WHEN c.status = \'invalid\' THEN 1 ELSE 0 END) AS invalid_count,
                    SUM(CASE WHEN c.status IN (\'new\', \'following\', \'intent\') THEN 1 ELSE 0 END) AS pending_count
             ' . self::JOINS . '
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE ' . $whereSql . '
             GROUP BY u.id, u.real_name, d.name
             ORDER BY deal_count DESC, total DESC',
            $params
        );
    }

    /**
     * 按日期统计新增 / 成交趋势
     */
    public static function dailyTrend(array $filters, string $from, string $to): array
    {
        // 新增客资趋势
        $filtersCreated = $filters;
        $filtersCreated['created_from'] = $from;
        $filtersCreated['created_to']   = $to;
        unset($filtersCreated['status'], $filtersCreated['follow_from'], $filtersCreated['follow_to']);
        [$whereCreated, $paramsCreated] = self::buildWhere($filtersCreated);

        $createdRows = Database::all(
            'SELECT substr(c.created_at, 1, 10) AS d, COUNT(*) AS total ' . self::JOINS . '
             WHERE ' . $whereCreated . '
             GROUP BY substr(c.created_at, 1, 10)',
            $paramsCreated
        );

        // 成交趋势（以跟进记录中状态变为成交为准）
        $dealSql = 'SELECT substr(f.follow_at, 1, 10) AS d, COUNT(DISTINCT f.customer_id) AS total
                    FROM followups f
                    INNER JOIN customers c ON c.id = f.customer_id
                    WHERE f.status_after = ? AND f.follow_at >= ? AND f.follow_at <= ?';
        $dealParams = ['deal', $from . ' 00:00:00', $to . ' 23:59:59'];
        if (!empty($filters['assigned_to']) && $filters['assigned_to'] !== 'none') {
            $dealSql .= ' AND c.assigned_to = ?';
            $dealParams[] = (int) $filters['assigned_to'];
        }
        if (!empty($filters['department_id'])) {
            $dealSql .= ' AND c.department_id = ?';
            $dealParams[] = (int) $filters['department_id'];
        }
        $dealSql .= ' GROUP BY substr(f.follow_at, 1, 10)';
        $dealRows = Database::all($dealSql, $dealParams);

        $createdMap = [];
        foreach ($createdRows as $row) {
            $createdMap[(string) $row['d']] = (int) $row['total'];
        }
        $dealMap = [];
        foreach ($dealRows as $row) {
            $dealMap[(string) $row['d']] = (int) $row['total'];
        }

        // 填充连续日期
        $result = [];
        $cursor = strtotime($from);
        $end    = strtotime($to);
        if ($cursor === false || $end === false) {
            return $result;
        }
        while ($cursor <= $end) {
            $day = date('Y-m-d', $cursor);
            $result[] = [
                'date'    => $day,
                'created' => $createdMap[$day] ?? 0,
                'deal'    => $dealMap[$day] ?? 0,
            ];
            $cursor += 86400;
        }

        return $result;
    }

    /**
     * 需要自动回收的客资
     */
    public static function stalledList(int $days, int $limit = 500): array
    {
        $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
        $skip = (array) config('business.recycle_skip_statuses', []);
        $placeholders = implode(', ', array_fill(0, max(1, count($skip)), '?'));
        $sql = 'SELECT c.*, u.real_name AS owner_name ' . self::JOINS . '
                WHERE c.assigned_to IS NOT NULL
                  AND c.status NOT IN (' . ($skip ? $placeholders : "''" ) . ')
                  AND ((c.last_follow_at IS NULL AND c.assigned_at <= ?) OR c.last_follow_at <= ?)
                ORDER BY c.assigned_at ASC
                LIMIT ' . (int) $limit;
        $params = array_merge($skip ?: [], [$cutoff, $cutoff]);
        return Database::all($sql, $params);
    }
}
