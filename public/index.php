<?php
/**
 * 应用入口
 */

use App\Support\Router;

require dirname(__DIR__) . '/src/bootstrap.php';

// 会话
session_name((string) config('security.session_name', 'crm_session'));
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => base_path_prefix() === '' ? '/' : base_path_prefix(),
    'httponly' => true,
    // HTTPS 部署时附加 Secure，避免会话 Cookie 经明文信道泄露
    'secure'   => (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
    'samesite' => 'Lax',
]);
session_start();

// 调试模式下输出异常细节
try {
    $router = new Router();
    require BASE_PATH . '/routes/web.php';
    $router->dispatch();
} catch (\Throwable $e) {
    if (config('app.debug')) {
        http_response_code(500);
        echo '<pre style="font:13px/1.6 monospace;padding:24px;background:#1e293b;color:#f8fafc">';
        echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "\n\n";
        echo htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8');
        echo '</pre>';
    } else {
        error_log((string) $e);
        abort(500, '系统繁忙，请稍后再试。');
    }
}
