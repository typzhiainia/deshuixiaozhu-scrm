<?php

namespace App\Support;

use App\Models\LoginLog;

/**
 * 登录会话与当前用户
 */
class Auth
{
    private static ?array $user = null;
    private static bool $resolved = false;

    /**
     * 当前登录用户（含角色与权限），未登录返回 null
     */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;
        self::$user = null;

        $uid = $_SESSION['uid'] ?? null;
        if (empty($uid)) {
            return null;
        }

        try {
            $row = Database::one(
                'SELECT u.*, r.name AS role_name, r.code AS role_code, r.permissions AS role_permissions,
                        d.name AS department_name
                 FROM users u
                 LEFT JOIN roles r ON r.id = u.role_id
                 LEFT JOIN departments d ON d.id = u.department_id
                 WHERE u.id = ?',
                [(int) $uid]
            );
        } catch (\Throwable $e) {
            return null;
        }

        if (!$row || (int) $row['status'] !== 1) {
            unset($_SESSION['uid']);
            return null;
        }

        $row['permissions'] = self::decodePermissions($row['role_permissions'] ?? '[]');
        self::$user = $row;

        return self::$user;
    }

    /**
     * 权限列表解码
     */
    public static function decodePermissions($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            if (self::expectsJson()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['error' => '未登录'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            redirect('/login');
        }
    }

    /**
     * 校验账号密码；成功返回 null，失败返回错误信息
     *
     * @param bool $startSession 为 false 时仅绑定进程内用户上下文（用于无状态 API 登录，不改动 Web 会话）
     */
    public static function attempt(string $username, string $password, string $channel = 'web', bool $startSession = true): ?string
    {
        if ($username === '' || $password === '') {
            self::logAttempt($username, null, $channel, false, '请输入账号与密码');
            return '请输入账号与密码';
        }

        $user = Database::one('SELECT * FROM users WHERE username = ?', [$username]);
        if (!$user) {
            self::logAttempt($username, null, $channel, false, '账号不存在或密码不正确');
            return '账号或密码不正确';
        }

        if (!empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {
            $minutes = max(1, (int) ceil((strtotime((string) $user['locked_until']) - time()) / 60));
            self::logAttempt($username, (int) $user['id'], $channel, false, '账号已临时锁定');
            return '账号已被临时锁定，请 ' . $minutes . ' 分钟后再试';
        }

        if ((int) $user['status'] !== 1) {
            self::logAttempt($username, (int) $user['id'], $channel, false, '账号已停用');
            return '账号已停用，请联系管理员';
        }

        if (!password_verify($password, (string) $user['password'])) {
            self::recordFailure($user);
            self::logAttempt($username, (int) $user['id'], $channel, false, '密码错误');
            return '账号或密码不正确';
        }

        Database::update('users', [
            'login_fails'   => 0,
            'locked_until'  => null,
            'last_login_at' => now(),
        ], 'id = ?', [(int) $user['id']]);

        if ($startSession) {
            self::login((int) $user['id']);
        } else {
            self::actingAs((int) $user['id']);
        }
        self::logAttempt($username, (int) $user['id'], $channel, true, null);

        return null;
    }

    /**
     * 记录登录尝试结果（成功 / 失败）
     */
    private static function logAttempt(string $username, ?int $userId, string $channel, bool $success, ?string $reason): void
    {
        try {
            LoginLog::record([
                'username' => $username,
                'user_id'  => $userId,
                'channel'  => $channel,
                'success'  => $success,
                'reason'   => $reason,
            ]);
        } catch (\Throwable $e) {
            // 日志失败不影响登录主流程
        }
    }

    private static function recordFailure(array $user): void
    {
        $max     = (int) config('security.login_max_fail', 5);
        $minutes = (int) config('security.lock_minutes', 15);
        $uid     = (int) $user['id'];

        Database::transaction(static function () use ($uid, $max, $minutes): void {
            Database::run('UPDATE users SET login_fails = COALESCE(login_fails, 0) + 1 WHERE id = ?', [$uid]);
            $fails = (int) Database::value('SELECT login_fails FROM users WHERE id = ?', [$uid], 0);
            if ($fails >= $max) {
                Database::update('users', [
                    'locked_until' => date('Y-m-d H:i:s', time() + $minutes * 60),
                    'login_fails'  => 0,
                ], 'id = ?', [$uid]);
            }
        });
    }

    public static function login(int $userId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['uid']  = $userId;
        $_SESSION['__csrf'] = bin2hex(random_bytes(24));
        self::$resolved = false;
        self::$user = null;
    }

    /**
     * 仅在当前进程内绑定登录用户（不读写 Session Cookie，适用于 API Token 鉴权与测试）
     */
    public static function actingAs(int $userId): ?array
    {
        self::$resolved = true;
        self::$user = null;

        try {
            $row = Database::one(
                'SELECT u.*, r.name AS role_name, r.code AS role_code, r.permissions AS role_permissions,
                        d.name AS department_name
                 FROM users u
                 LEFT JOIN roles r ON r.id = u.role_id
                 LEFT JOIN departments d ON d.id = u.department_id
                 WHERE u.id = ?',
                [$userId]
            );
        } catch (\Throwable $e) {
            return null;
        }

        if (!$row || (int) $row['status'] !== 1) {
            return null;
        }

        $row['permissions'] = self::decodePermissions($row['role_permissions'] ?? '[]');
        self::$user = $row;

        return self::$user;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
            }
            session_destroy();
        }
        self::$resolved = false;
        self::$user = null;
    }

    /**
     * 注销指定员工的 API Token（可保留当前设备 token）
     */
    public static function revokeTokens(int $userId, ?string $exceptToken = null): void
    {
        try {
            if ($exceptToken !== null && $exceptToken !== '') {
                Database::delete('user_tokens', 'user_id = ? AND token <> ?', [$userId, $exceptToken]);
            } else {
                Database::delete('user_tokens', 'user_id = ?', [$userId]);
            }
        } catch (\Throwable $e) {
            // user_tokens 表尚未初始化时忽略
        }
    }

    /**
     * 修改当前用户密码并吊销旧 API Token
     */
    public static function updatePassword(int $userId, string $newPassword, ?string $keepToken = null): void
    {
        Database::update('users', [
            'password'   => password_hash($newPassword, PASSWORD_DEFAULT),
            'updated_at' => now(),
        ], 'id = ?', [$userId]);

        self::revokeTokens($userId, $keepToken);
    }

    public static function expectsJson(): bool
    {
        if (str_starts_with(current_path(), '/api/')) {
            return true;
        }
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        return strpos($accept, 'application/json') !== false;
    }

    public static function refresh(): void
    {
        self::$resolved = false;
        self::$user = null;
    }
}
