<?php

namespace App\Models;

use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

class User extends Model
{
    protected static string $table = 'users';

    public const SELECT_FIELDS = 'u.id, u.username, u.real_name, u.phone, u.email, u.role_id, u.department_id,
        u.status, u.max_claim_per_day, u.remark, u.last_login_at, u.created_at,
        r.name AS role_name, r.code AS role_code, d.name AS department_name';

    public static function findWithRole($id): ?array
    {
        return Database::one(
            'SELECT ' . self::SELECT_FIELDS . '
             FROM users u
             LEFT JOIN roles r ON r.id = u.role_id
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.id = ?',
            [$id]
        );
    }

    public static function findByUsername(string $username): ?array
    {
        return Database::one('SELECT * FROM users WHERE username = ?', [$username]);
    }

    /**
     * 员工列表（支持关键字 / 部门 / 角色 / 状态筛选）
     */
    public static function paginate(array $filters, int $page, int $perPage): array
    {
        $where  = ['1 = 1'];
        $params = [];

        // 非全局权限的管理者，只能看到本部门员工
        if (Acl::scope() === Acl::SCOPE_DEPT) {
            $where[]  = 'u.department_id = ?';
            $params[] = (int) (Auth::user()['department_id'] ?? 0);
        }

        if (!empty($filters['keyword'])) {
            $where[] = '(u.username LIKE ? OR u.real_name LIKE ? OR u.phone LIKE ?)';
            $kw = '%' . $filters['keyword'] . '%';
            $params[] = $kw;
            $params[] = $kw;
            $params[] = $kw;
        }
        if (!empty($filters['department_id'])) {
            $where[]  = 'u.department_id = ?';
            $params[] = (int) $filters['department_id'];
        }
        if (!empty($filters['role_id'])) {
            $where[]  = 'u.role_id = ?';
            $params[] = (int) $filters['role_id'];
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where[]  = 'u.status = ?';
            $params[] = (int) $filters['status'];
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) FROM users u WHERE ' . $whereSql, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);

        $sql = 'SELECT ' . self::SELECT_FIELDS . ',
                       (SELECT COUNT(*) FROM customers c WHERE c.assigned_to = u.id) AS customer_count,
                       (SELECT COUNT(*) FROM customers c WHERE c.assigned_to = u.id AND c.status = \'deal\') AS deal_count
                FROM users u
                LEFT JOIN roles r ON r.id = u.role_id
                LEFT JOIN departments d ON d.id = u.department_id
                WHERE ' . $whereSql . '
                ORDER BY u.status DESC, u.id ASC
                LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);

        return [
            'items' => Database::all($sql, $params),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    /**
     * 全部员工的 ID => 姓名映射，用于把 user_id 还原成姓名
     *
     * 不能拿 Acl::assignableUsers() 当映射表：那个列表按数据范围过滤，
     * 部门主管只拿得到本部门员工，范围外的人会被显示成「未知员工」。
     *
     * @return array<int,string>
     */
    public static function nameMap(): array
    {
        $map = [];
        foreach (Database::all('SELECT id, real_name FROM users ORDER BY id') as $row) {
            $map[(int) $row['id']] = (string) $row['real_name'];
        }
        return $map;
    }

    /**
     * 员工负载统计（按当前用户数据范围过滤，用于分配与工作台参考）
     */
    public static function loadStats(): array
    {
        $where  = ['u.status = 1'];
        $params = [];
        $scope  = Acl::scope();
        if ($scope === Acl::SCOPE_DEPT) {
            $dept = (int) (Auth::user()['department_id'] ?? 0);
            if ($dept > 0) {
                $where[]  = 'u.department_id = ?';
                $params[] = $dept;
            } else {
                $where[]  = 'u.id = ?';
                $params[] = (int) Auth::id();
            }
        } elseif ($scope === Acl::SCOPE_SELF) {
            $where[]  = 'u.id = ?';
            $params[] = (int) Auth::id();
        }

        $rows = Database::all(
            'SELECT u.id, u.real_name, u.department_id, d.name AS department_name,
                    COUNT(c.id) AS total,
                    SUM(CASE WHEN c.status IN (\'following\', \'intent\') THEN 1 ELSE 0 END) AS active
             FROM users u
             LEFT JOIN customers c ON c.assigned_to = u.id
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY u.id, u.real_name, u.department_id, d.name
             ORDER BY total DESC',
            $params
        );
        foreach ($rows as &$row) {
            $row['total']  = (int) $row['total'];
            $row['active'] = (int) $row['active'];
        }
        return $rows;
    }

    /**
     * 今日已领取数量
     */
    public static function claimedToday(int $userId): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM customer_logs
             WHERE action = \'claim\' AND operator_id = ? AND created_at >= ?',
            [$userId, today() . ' 00:00:00'],
            0
        );
    }

    public static function claimLimit(array $user): int
    {
        $limit = (int) ($user['max_claim_per_day'] ?? 0);
        return $limit > 0 ? $limit : (int) config('business.claim_limit_per_day', 5);
    }
}
