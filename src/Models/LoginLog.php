<?php

namespace App\Models;

use App\Support\Database;

/**
 * 登录日志：成功 / 失败、Web / App、IP、设备信息
 */
class LoginLog extends Model
{
    protected static string $table = 'login_logs';
    protected static array $timestampColumns = ['created_at'];

    public static function record(array $data): void
    {
        Database::insert('login_logs', [
            'user_id'    => $data['user_id'] ?? null,
            'username'   => $data['username'] ?? null,
            'channel'    => in_array($data['channel'] ?? '', ['web', 'api'], true) ? $data['channel'] : 'web',
            'success'    => !empty($data['success']) ? 1 : 0,
            'reason'     => $data['reason'] ?? null,
            'ip'         => $data['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null),
            'user_agent' => $data['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null),
            'created_at' => now(),
        ]);
    }

    public static function paginate(array $filters, int $page, int $perPage): array
    {
        $where  = ['1 = 1'];
        $params = [];

        if (!empty($filters['keyword'])) {
            $kw = '%' . $filters['keyword'] . '%';
            $where[] = '(username LIKE ? OR ip LIKE ? OR user_agent LIKE ? OR reason LIKE ?)';
            array_push($params, $kw, $kw, $kw, $kw);
        }
        if (isset($filters['success']) && $filters['success'] !== '') {
            $where[]  = 'success = ?';
            $params[] = (int) $filters['success'];
        }
        if (!empty($filters['channel'])) {
            $where[]  = 'channel = ?';
            $params[] = (string) $filters['channel'];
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
        $total = (int) Database::value('SELECT COUNT(*) FROM login_logs WHERE ' . $whereSql, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);

        $items = Database::all(
            'SELECT * FROM login_logs WHERE ' . $whereSql . '
             ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage),
            $params
        );

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
}
