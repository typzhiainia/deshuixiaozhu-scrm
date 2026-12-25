<?php

namespace App\Models;

use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;
use App\Support\PhoneArea;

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
    /** 单个标签清洗：去空白、逗号与 LIKE 通配符，限长 20 */
    public static function normalizeTag(string $tag): string
    {
        $tag = trim(str_replace([',', '，', '、', ';', '；', '%', '_', "\n", "\r"], ' ', $tag));
        $tag = preg_replace('/\s+/u', ' ', $tag);
        return mb_substr($tag, 0, 20);
    }

    /** 标签串规范化为 ",a,b,"（最多 10 个、去重）；无标签返回 null */
    public static function normalizeTags(?string $raw): ?string
    {
        $parts = preg_split('/[,，、;；\n]+/u', (string) $raw) ?: [];
        $tags = [];
        foreach ($parts as $p) {
            $p = self::normalizeTag($p);
            if ($p !== '' && !in_array($p, $tags, true)) {
                $tags[] = $p;
            }
        }
        $tags = array_slice($tags, 0, 10);
        return $tags ? ',' . implode(',', $tags) . ',' : null;
    }

    /** @return array<int,string> */
    public static function tagList(?string $stored): array
    {
        return array_values(array_filter(explode(',', (string) $stored), static fn($t) => $t !== ''));
    }

    /** 当前可见范围内的常用标签（带数量） */
    public static function popularTags(int $limit = 30): array
    {
        [$whereSql, $params] = self::buildWhere([]);
        $rows = Database::all('SELECT c.tags ' . self::JOINS . ' WHERE ' . $whereSql . " AND c.tags IS NOT NULL AND c.tags <> '' LIMIT 5000", $params);
        $count = [];
        foreach ($rows as $r) {
            foreach (self::tagList($r['tags']) as $t) {
                $count[$t] = ($count[$t] ?? 0) + 1;
            }
        }
        arsort($count);
        return array_slice($count, 0, $limit, true);
    }

    /**
     * 可见范围内的重复客户分组（同手机号 / 同微信号，各取重复数大于 1 的）
     *
     * @return array<int,array{type:string,key:string,items:array}>
     */
    public static function duplicateGroups(int $limit = 50): array
    {
        [$whereSql, $params] = self::buildWhere([]);
        $groups = [];
        foreach (['phone' => '手机号', 'wechat' => '微信号'] as $col => $label) {
            $keys = Database::all(
                'SELECT c.' . $col . ' AS k, COUNT(*) AS n ' . self::JOINS . ' WHERE ' . $whereSql
                . ' AND c.' . $col . " IS NOT NULL AND c.$col <> '' GROUP BY c.$col HAVING COUNT(*) > 1 ORDER BY n DESC LIMIT " . (int) $limit,
                $params
            );
            foreach ($keys as $row) {
                $items = Database::all(
                    'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . ' WHERE ' . $whereSql . ' AND c.' . $col . ' = ? ORDER BY c.id ASC',
                    array_merge($params, [$row['k']])
                );
                $groups[] = ['type' => $label, 'key' => (string) $row['k'], 'items' => $items];
            }
        }
        return $groups;
    }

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
            // 长期未跟进（含从未跟进），与 stalledList 同口径：排除已成交 / 无效等豁免状态
            $days = (int) ($filters['stalled_days'] ?? config('business.auto_recycle_days', 15));
            $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
            $skip = (array) config('business.recycle_skip_statuses', []);
            if ($skip) {
                $placeholders = implode(', ', array_fill(0, count($skip), '?'));
                $where[] = 'c.status NOT IN (' . $placeholders . ')';
                $params  = array_merge($params, $skip);
            }
            $where[]  = 'c.assigned_to IS NOT NULL AND ((c.last_follow_at IS NULL AND c.assigned_at <= ?) OR c.last_follow_at <= ?)';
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
        if (!empty($filters['tag'])) {
            $where[]  = 'c.tags LIKE ?';
            $params[] = '%,' . self::normalizeTag((string) $filters['tag']) . ',%';
        }
        if (!empty($filters['industry'])) {
            $where[]  = 'c.industry = ?';
            $params[] = $filters['industry'];
        }
        if (!empty($filters['region'])) {
            $where[]  = 'c.region = ?';
            $params[] = $filters['region'];
        }
        // 号码归属地（由手机号号段自动识别后落库）
        if (!empty($filters['province'])) {
            $where[]  = 'c.phone_province = ?';
            $params[] = $filters['province'];
        }
        if (!empty($filters['city'])) {
            $where[]  = 'c.phone_city = ?';
            $params[] = $filters['city'];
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
     * 按手机号查重：返回同号码的已有客资（含跟进人 / 状态），供录入与导入拦截
     *
     * $exceptId 用于编辑场景，排除客资自身。
     */
    public static function findByPhone(string $phone, ?int $exceptId = null): ?array
    {
        $phone = trim($phone);
        if ($phone === '') {
            return null;
        }
        $sql = 'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . ' WHERE c.phone = ?';
        $params = [$phone];
        if ($exceptId !== null) {
            $sql .= ' AND c.id <> ?';
            $params[] = $exceptId;
        }
        $sql .= ' ORDER BY c.id ASC LIMIT 1';
        return Database::one($sql, $params);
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
        $allowed = ['status', 'priority', 'source', 'intent', 'assigned_to', 'department_id',
            'industry', 'region', 'phone_province', 'phone_city'];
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
     *
     * 关键点：部门的取值必须来自「负责人当前所属部门」（u.department_id），
     * 而不是客资上缓存的 department_id。否则：
     *   1. 员工调岗后，报表里的部门仍是客资上的旧部门，与组织关系错位；
     *   2. 名下客资横跨多个部门时，同一个员工会被拆成多行，业绩被重复统计。
     * 这里按 u.id 聚合，保证一个员工永远只有一行。
     */
    public static function performanceByUser(array $filters = []): array
    {
        [$whereSql, $params] = self::buildWhere($filters);

        return Database::all(
            'SELECT u.id AS user_id, u.real_name, od.name AS department_name,
                    COUNT(c.id) AS total,
                    SUM(CASE WHEN c.status = \'deal\' THEN 1 ELSE 0 END) AS deal_count,
                    SUM(CASE WHEN c.status = \'deal\' THEN COALESCE(c.deal_amount, 0) ELSE 0 END) AS deal_amount,
                    SUM(CASE WHEN c.status = \'intent\' THEN 1 ELSE 0 END) AS intent_count,
                    SUM(CASE WHEN c.status = \'invalid\' THEN 1 ELSE 0 END) AS invalid_count,
                    SUM(CASE WHEN c.status IN (\'new\', \'following\', \'intent\') THEN 1 ELSE 0 END) AS pending_count
             FROM customers c
             INNER JOIN users u ON u.id = c.assigned_to
             LEFT JOIN departments od ON od.id = u.department_id
             WHERE ' . $whereSql . '
             GROUP BY u.id, u.real_name, od.name
             ORDER BY deal_count DESC, total DESC',
            $params
        );
    }

    /**
     * 按部门维度汇总（组织层级视角）
     *
     * 与 performanceByUser 互补：部门取自客资的归属部门（c.department_id），
     * 该字段在分配 / 领取 / 员工调岗时都会同步，因此能反映客资真实的组织归属。
     */
    public static function departmentSummary(array $filters = []): array
    {
        [$whereSql, $params] = self::buildWhere($filters);

        return Database::all(
            'SELECT d.id AS department_id, d.name AS department_name,
                    COUNT(c.id) AS total,
                    COUNT(DISTINCT c.assigned_to) AS owner_count,
                    SUM(CASE WHEN c.status = \'deal\' THEN 1 ELSE 0 END) AS deal_count,
                    SUM(CASE WHEN c.status = \'deal\' THEN COALESCE(c.deal_amount, 0) ELSE 0 END) AS deal_amount,
                    SUM(CASE WHEN c.status = \'intent\' THEN 1 ELSE 0 END) AS intent_count,
                    SUM(CASE WHEN c.status = \'invalid\' THEN 1 ELSE 0 END) AS invalid_count,
                    SUM(CASE WHEN c.status IN (\'new\', \'following\', \'intent\') THEN 1 ELSE 0 END) AS pending_count
             ' . self::JOINS . '
             WHERE ' . $whereSql . ' AND c.assigned_to IS NOT NULL
             GROUP BY d.id, d.name
             ORDER BY total DESC, d.id ASC',
            $params
        );
    }

    /**
     * 号码归属地分布：省份 + 城市两级的客户数
     *
     * 一次查询同时得到「省份合计」与「省内城市明细」，供筛选下拉与统计卡片复用。
     *
     * @return array<int,array{province:string,city:string,total:int}>
     */
    public static function areaBreakdown(array $filters = [], int $limit = 1000): array
    {
        [$whereSql, $params] = self::buildWhere($filters);
        $whereSql .= " AND c.phone_province IS NOT NULL AND c.phone_province <> ''";

        $rows = Database::all(
            'SELECT c.phone_province AS province, c.phone_city AS city, COUNT(*) AS total
             ' . self::JOINS . '
             WHERE ' . $whereSql . '
             GROUP BY c.phone_province, c.phone_city
             ORDER BY total DESC, c.phone_province ASC, c.phone_city ASC
             LIMIT ' . (int) $limit,
            $params
        );

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'province' => (string) $row['province'],
                'city'     => (string) ($row['city'] ?? ''),
                'total'    => (int) $row['total'],
            ];
        }
        return $result;
    }

    /**
     * 写入客资前，按手机号号段补全归属地字段
     *
     * 归属地随号码一起落库，筛选与统计都能走普通 SQL 索引，
     * 不必在查询时对每行号码实时解析。
     */
    public static function attachPhoneArea(array $data): array
    {
        $area = PhoneArea::lookup($data['phone'] ?? null);
        $data['phone_province'] = $area['province'] ?? null;
        $data['phone_city']     = $area['city'] ?? null;
        return $data;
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

        // 成交趋势（以跟进记录中状态变为成交为准，按当前用户数据范围隔离）
        $dealSql = 'SELECT substr(f.follow_at, 1, 10) AS d, COUNT(DISTINCT f.customer_id) AS total
                    FROM followups f
                    INNER JOIN customers c ON c.id = f.customer_id
                    WHERE f.status_after = ? AND f.follow_at >= ? AND f.follow_at <= ?';
        $dealParams = ['deal', $from . ' 00:00:00', $to . ' 23:59:59'];
        [$scopeSql, $scopeParams] = Acl::customerScope('c');
        if ($scopeSql !== '') {
            $dealSql .= ' AND ' . $scopeSql;
            $dealParams = array_merge($dealParams, $scopeParams);
        }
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
     *
     * @param bool $applyScope 默认按当前登录人的数据范围过滤；定时任务（autoRecycle）传 false
     */
    public static function stalledList(int $days, int $limit = 500, bool $applyScope = true): array
    {
        $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
        $skip = (array) config('business.recycle_skip_statuses', []);
        $placeholders = implode(', ', array_fill(0, max(1, count($skip)), '?'));

        $where  = [
            'c.assigned_to IS NOT NULL',
            'c.status NOT IN (' . ($skip ? $placeholders : "''") . ')',
            '((c.last_follow_at IS NULL AND c.assigned_at <= ?) OR c.last_follow_at <= ?)',
        ];
        $params = array_merge($skip ?: [], [$cutoff, $cutoff]);

        if ($applyScope) {
            [$scopeSql, $scopeParams] = Acl::customerScope('c');
            if ($scopeSql !== '') {
                $where[] = $scopeSql;
                $params  = array_merge($params, $scopeParams);
            }
        }

        $sql = 'SELECT c.*, u.real_name AS owner_name ' . self::JOINS . '
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY c.assigned_at ASC
                LIMIT ' . (int) $limit;
        return Database::all($sql, $params);
    }
}
