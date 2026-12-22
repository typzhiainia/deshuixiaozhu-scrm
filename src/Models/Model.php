<?php

namespace App\Models;

use App\Support\Database;

/**
 * 基础模型
 */
abstract class Model
{
    protected static string $table = '';
    protected static string $primaryKey = 'id';
    protected static array $timestampColumns = ['created_at', 'updated_at'];

    public static function table(): string
    {
        return static::$table;
    }

    public static function find($id): ?array
    {
        return Database::one(
            'SELECT * FROM ' . static::$table . ' WHERE ' . static::$primaryKey . ' = ?',
            [$id]
        );
    }

    public static function insert(array $data): int
    {
        $now = now();
        foreach (static::$timestampColumns as $column) {
            if (!array_key_exists($column, $data)) {
                $data[$column] = $now;
            }
        }
        return Database::insert(static::$table, $data);
    }

    public static function updateById($id, array $data): int
    {
        if (in_array('updated_at', static::$timestampColumns, true) && !array_key_exists('updated_at', $data)) {
            $data['updated_at'] = now();
        }
        return Database::update(
            static::$table,
            $data,
            static::$primaryKey . ' = ?',
            [$id]
        );
    }

    public static function deleteById($id): int
    {
        return Database::delete(static::$table, static::$primaryKey . ' = ?', [$id]);
    }

    public static function count(string $where = '1 = 1', array $params = []): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM ' . static::$table . ' WHERE ' . $where, $params, 0);
    }
}
