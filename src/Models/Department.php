<?php

namespace App\Models;

use App\Support\Database;

class Department extends Model
{
    protected static string $table = 'departments';
    protected static array $timestampColumns = ['created_at'];

    public static function options(): array
    {
        $options = [];
        foreach (Database::all('SELECT id, name FROM departments ORDER BY id') as $row) {
            $options[(int) $row['id']] = $row['name'];
        }
        return $options;
    }

    public static function allWithStats(): array
    {
        return Database::all(
            'SELECT d.*,
                    (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.status = 1) AS user_count,
                    (SELECT COUNT(*) FROM customers c WHERE c.department_id = d.id) AS customer_count
             FROM departments d ORDER BY d.id'
        );
    }
}
