<?php

namespace App\Models;

use App\Support\Database;

/**
 * 产品模型
 */
class Product extends Model
{
    protected static string $table = 'products';

    public static function paginate(array $filters, int $page, int $perPage): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['keyword'])) {
            $kw = '%' . trim((string) $filters['keyword']) . '%';
            $where[] = '(name LIKE ? OR code LIKE ? OR category LIKE ?)';
            array_push($params, $kw, $kw, $kw);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where[] = 'status = ?';
            $params[] = (int) $filters['status'];
        }
        if (!empty($filters['category'])) {
            $where[] = 'category = ?';
            $params[] = (string) $filters['category'];
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) FROM products WHERE ' . $whereSql, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $items = Database::all(
            'SELECT * FROM products WHERE ' . $whereSql . ' ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage),
            $params
        );

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function activeList(): array
    {
        return Database::all('SELECT * FROM products WHERE status = 1 ORDER BY category ASC, name ASC');
    }

    public static function categories(): array
    {
        $rows = Database::all("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category <> '' ORDER BY category ASC");
        return array_values(array_map(static fn($r) => (string) $r['category'], $rows));
    }
}
