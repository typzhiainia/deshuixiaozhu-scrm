<?php

namespace App\Support;

/**
 * 权限判定（RBAC）与数据范围控制
 *
 * 数据范围由权限点推导：
 *   data.all  -> 全部数据
 *   data.dept -> 本部门数据
 *   默认      -> 本人数据
 */
class Acl
{
    public const SCOPE_ALL  = 'all';
    public const SCOPE_DEPT = 'dept';
    public const SCOPE_SELF = 'self';

    /**
     * 全部权限点 [key => 名称]
     */
    public static function allPermissions(): array
    {
        $flat = [];
        foreach (($GLOBALS['permission_groups'] ?? []) as $group) {
            foreach ($group as $key => $label) {
                $flat[$key] = $label;
            }
        }
        return $flat;
    }

    public static function permissionGroups(): array
    {
        return $GLOBALS['permission_groups'] ?? [];
    }

    public static function permissions(): array
    {
        $user = Auth::user();
        return $user['permissions'] ?? [];
    }

    public static function isSuperAdmin(): bool
    {
        return in_array('*', self::permissions(), true);
    }

    /**
     * 是否拥有某权限（支持通配 *）
     */
    public static function can(string $permission): bool
    {
        if (!Auth::check()) {
            return false;
        }
        $list = self::permissions();
        if (in_array('*', $list, true)) {
            return true;
        }
        if (in_array($permission, $list, true)) {
            return true;
        }
        // 支持 customer.* 通配
        $parts = explode('.', $permission);
        if (count($parts) === 2) {
            return in_array($parts[0] . '.*', $list, true);
        }
        return false;
    }

    public static function canAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::can($permission)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 是否可见公海池：需领取 / 分配权限，或全量数据范围
     */
    public static function canViewPool(): bool
    {
        return self::canAny(['customer.claim', 'customer.assign']) || self::can('data.all');
    }

    /**
     * 无权限则中断请求
     */
    public static function authorize(string $permission, string $message = ''): void
    {
        if (!self::can($permission)) {
            abort(403, $message !== '' ? $message : '您没有「' . (self::allPermissions()[$permission] ?? $permission) . '」的操作权限。');
        }
    }

    /**
     * 当前数据范围
     */
    public static function scope(): string
    {
        if (self::isSuperAdmin() || self::can('data.all')) {
            return self::SCOPE_ALL;
        }
        if (self::can('data.dept')) {
            return self::SCOPE_DEPT;
        }
        return self::SCOPE_SELF;
    }

    public static function scopeLabel(?string $scope = null): string
    {
        $scope = $scope ?? self::scope();
        return [
            self::SCOPE_ALL  => '全部数据',
            self::SCOPE_DEPT => '本部门数据',
            self::SCOPE_SELF => '本人数据',
        ][$scope] ?? $scope;
    }

    /**
     * 生成客户表的数据范围 SQL 片段（用于 WHERE 追加）
     *
     * @return array{0:string,1:array} [sql, params]
     */
    public static function customerScope(string $alias = 'c'): array
    {
        $scope = self::scope();
        if ($scope === self::SCOPE_ALL) {
            return ['', []];
        }
        if ($scope === self::SCOPE_DEPT) {
            $dept = (int) (Auth::user()['department_id'] ?? 0);
            if ($dept <= 0) {
                return [$alias . '.assigned_to = ?', [(int) Auth::id()]];
            }
            return [$alias . '.department_id = ?', [$dept]];
        }
        return [$alias . '.assigned_to = ?', [(int) Auth::id()]];
    }

    /**
     * 是否可以查看/操作某条客户记录
     */
    public static function canAccessCustomer(array $customer): bool
    {
        if (self::isSuperAdmin() || self::scope() === self::SCOPE_ALL) {
            return true;
        }

        // 公海池客资：具备领取/分配权限的员工均可查看
        if (empty($customer['assigned_to'])) {
            if ((int) ($customer['created_by'] ?? 0) === (int) Auth::id()) {
                return true;
            }
            return self::canAny(['customer.claim', 'customer.assign']);
        }

        if (self::scope() === self::SCOPE_DEPT) {
            $dept = (int) (Auth::user()['department_id'] ?? 0);
            return $dept > 0 && (int) ($customer['department_id'] ?? 0) === $dept;
        }
        return (int) ($customer['assigned_to'] ?? 0) === (int) Auth::id();
    }

    /**
     * 是否可编辑指定客户（员工仅能编辑自己名下的，且不能改归属）
     */
    public static function canEditCustomer(array $customer): bool
    {
        if (!self::can('customer.edit')) {
            return false;
        }
        // 公海客资：仅有分配权限者或录入人可编辑
        if (empty($customer['assigned_to'])) {
            return self::can('customer.assign') || (int) ($customer['created_by'] ?? 0) === (int) Auth::id();
        }
        return self::canAccessCustomer($customer);
    }

    /**
     * 可管理的员工 ID 列表（用于分配下拉框）
     *
     * @return array<int,string> [id => 显示名]
     */
    public static function assignableUsers(): array
    {
        $sql = 'SELECT u.id, u.real_name, d.name AS department_name
                FROM users u LEFT JOIN departments d ON d.id = u.department_id
                WHERE u.status = 1';
        $params = [];
        if (self::scope() === self::SCOPE_DEPT) {
            $sql .= ' AND u.department_id = ?';
            $params[] = (int) (Auth::user()['department_id'] ?? 0);
        } elseif (self::scope() === self::SCOPE_SELF) {
            $sql .= ' AND u.id = ?';
            $params[] = (int) Auth::id();
        }
        $sql .= ' ORDER BY u.department_id, u.id';

        $result = [];
        foreach (Database::all($sql, $params) as $row) {
            $prefix = $row['department_name'] ? '[' . $row['department_name'] . '] ' : '';
            $result[(int) $row['id']] = $prefix . $row['real_name'];
        }
        return $result;
    }
}
