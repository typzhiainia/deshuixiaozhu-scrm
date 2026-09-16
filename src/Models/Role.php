<?php

namespace App\Models;

use App\Support\Auth;
use App\Support\Database;

class Role extends Model
{
    protected static string $table = 'roles';

    public static function allWithStats(): array
    {
        return Database::all(
            'SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count
             FROM roles r ORDER BY r.id'
        );
    }

    public static function options(): array
    {
        $options = [];
        foreach (Database::all('SELECT id, name FROM roles ORDER BY id') as $row) {
            $options[(int) $row['id']] = $row['name'];
        }
        return $options;
    }

    public static function permissionsOf(array $role): array
    {
        return Auth::decodePermissions($role['permissions'] ?? '[]');
    }

    public static function savePermissions(int $roleId, array $permissions): void
    {
        Database::update('roles', [
            'permissions' => json_encode(array_values(array_unique($permissions)), JSON_UNESCAPED_UNICODE),
            'updated_at'  => now(),
        ], 'id = ?', [$roleId]);
    }

    /**
     * 角色被引用的员工数量
     */
    public static function userCount(int $roleId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM users WHERE role_id = ?', [$roleId], 0);
    }
}
