<?php
/**
 * 全局辅助函数
 */

use App\Support\Auth;
use App\Support\Database;

if (!function_exists('config')) {
    /**
     * 读取配置，支持 "database.driver" 点号语法
     */
    function config(?string $key = null, $default = null)
    {
        $cfg = $GLOBALS['config'] ?? [];
        if ($key === null) {
            return $cfg;
        }
        foreach (explode('.', $key) as $segment) {
            if (is_array($cfg) && array_key_exists($segment, $cfg)) {
                $cfg = $cfg[$segment];
            } else {
                return $default;
            }
        }
        return $cfg;
    }
}

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('base_path_prefix')) {
    /**
     * 应用部署的子目录（如部署在 /crm 下）
     */
    function base_path_prefix(): string
    {
        static $base = null;
        if ($base === null) {
            $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
            $dir = str_replace('\\', '/', dirname($script));
            $base = ($dir === '/' || $dir === '.' || $dir === '\\') ? '' : rtrim($dir, '/');
        }
        return $base;
    }
}

if (!function_exists('base_url')) {
    function base_url(string $path = ''): string
    {
        return base_path_prefix() . '/' . ltrim($path, '/');
    }
}

if (!function_exists('url')) {
    /**
     * 生成应用内链接
     */
    function url(string $path = '', array $query = []): string
    {
        $u = base_url($path);
        if ($query) {
            $u .= (strpos($u, '?') === false ? '?' : '&') . http_build_query($query);
        }
        return $u;
    }
}

if (!function_exists('current_path')) {
    /**
     * 当前请求路径（已剥离部署子目录），形如 /customers/12
     */
    function current_path(): string
    {
        if (isset($GLOBALS['__current_path'])) {
            return $GLOBALS['__current_path'];
        }
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $uri = is_string($uri) ? $uri : '/';
        $base = base_path_prefix();
        if ($base !== '' && strncmp($uri, $base, strlen($base)) === 0) {
            $uri = substr($uri, strlen($base));
        }
        return '/' . trim($uri, '/');
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path = '/', array $query = []): void
    {
        $target = url($path, $query);
        // AJAX 请求不发送 Location 头，改为返回跳转指令，交由前端无刷新处理
        if (is_ajax()) {
            json_response(['ok' => true, 'redirect' => $target]);
        }
        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('back')) {
    function back(string $fallback = '/'): void
    {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($ref !== '' && !str_contains($ref, "\r") && !str_contains($ref, "\n")) {
            $parsed = parse_url($ref);
            $refHost = strtolower((string) ($parsed['host'] ?? ''));
            $currentHost = strtolower((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
            if ($refHost !== '' && $currentHost !== '' && $refHost === $currentHost) {
                $path = (string) ($parsed['path'] ?? '/');
                $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
                header('Location: ' . $path . $query);
                exit;
            }
        }
        redirect($fallback);
    }
}

if (!function_exists('render')) {
    /**
     * 渲染视图文件为字符串
     */
    function render(string $template, array $data = []): string
    {
        $file = BASE_PATH . '/views/' . str_replace('.', '/', $template) . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('视图不存在: ' . $template);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }
}

if (!function_exists('view')) {
    /**
     * 输出视图（自动套用布局）
     */
    function view(string $template, array $data = [], ?string $layout = 'layouts.app'): void
    {
        $data['currentPath'] = current_path();
        $data['authUser']    = Auth::user();

        if ($layout === 'layouts.app' && !array_key_exists('sidebarBadges', $data)) {
            $data['sidebarBadges'] = \App\Services\NavigationService::sidebarBadges($data['authUser']);
        }

        $content = render($template, $data);

        if ($layout === null) {
            echo $content;
            return;
        }
        echo render($layout, array_merge($data, ['content' => $content]));
    }
}

if (!function_exists('abort')) {
    function abort(int $code = 404, string $message = ''): void
    {
        $titles = [
            403 => '403 无访问权限',
            404 => '404 页面不存在',
            419 => '419 页面已过期',
            500 => '500 服务器错误',
        ];
        $title = $titles[$code] ?? ($code . ' 请求错误');
        if ($message === '') {
            $message = '抱歉，当前请求无法继续处理。';
        }
        if (is_ajax()) {
            json_response(['ok' => false, 'code' => $code, 'message' => $message], $code);
        }
        http_response_code($code);
        echo render('errors.error', ['code' => $code, 'title' => $title, 'message' => $message]);
        exit;
    }
}

if (!function_exists('input')) {
    /**
     * 读取 POST 数据
     */
    function input(string $key, $default = null)
    {
        $value = $_POST[$key] ?? $default;
        return is_string($value) ? trim($value) : $value;
    }
}

if (!function_exists('query_param')) {
    /**
     * 读取 GET 数据
     */
    function query_param(string $key, $default = null)
    {
        $value = $_GET[$key] ?? $default;
        return is_string($value) ? trim($value) : $value;
    }
}

if (!function_exists('is_post')) {
    function is_post(): bool
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }
}

if (!function_exists('is_ajax')) {
    /**
     * 是否为前端无刷新（AJAX / fetch）或 API 请求
     */
    function is_ajax(): bool
    {
        if (str_starts_with(current_path(), '/api/')) {
            return true;
        }
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            return true;
        }
        return strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    }
}

if (!function_exists('json_response')) {
    /**
     * 输出 JSON 并结束请求
     */
    function json_response(array $payload, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('old')) {
    /**
     * 读取上次提交的回填值
     *
     * 回填数据按「目标页面」分桶存放：不同表单的字段名可能重名
     * （比如角色表单和客资表单都有 name、员工表单和客资表单都有 real_name），
     * 不隔离就会把 A 表单的值回填进 B 表单，甚至把用户填好的字段清空。
     */
    function old(string $key, $default = '')
    {
        $bucket = $_SESSION['__old'][current_path()] ?? [];
        return is_array($bucket) ? ($bucket[$key] ?? $default) : $default;
    }
}

if (!function_exists('flash')) {
    /**
     * 写入会话闪存消息：flash('success', '保存成功')
     */
    function flash(string $type = 'success', string $message = ''): void
    {
        if ($message === '' && $type !== '') {
            $message = $type;
            $type = 'success';
        }
        $_SESSION['__flash'][] = ['type' => $type, 'message' => $message];
    }
}

if (!function_exists('take_flashes')) {
    function take_flashes(): array
    {
        $flashes = $_SESSION['__flash'] ?? [];
        unset($_SESSION['__flash']);
        return $flashes;
    }
}

if (!function_exists('flash_errors')) {
    /**
     * 记录表单校验错误，按目标页面归档
     */
    function flash_errors(array $errors, ?string $scope = null): void
    {
        $_SESSION['__errors'][$scope ?? current_path()] = $errors;
    }
}

if (!function_exists('take_errors')) {
    /**
     * 取出当前页面的校验错误（取完即清，不会串到别的表单）
     */
    function take_errors(): array
    {
        $scope  = current_path();
        $errors = $_SESSION['__errors'][$scope] ?? [];
        unset($_SESSION['__errors'][$scope]);
        return $errors;
    }
}

if (!function_exists('flash_old')) {
    /**
     * 记住上次提交的输入，便于表单回填（按目标页面归档）
     */
    function flash_old(array $data, ?string $scope = null): void
    {
        foreach (['_token', 'password', 'password_confirmation', 'new_password', 'new_password_confirmation'] as $secret) {
            unset($data[$secret]);
        }
        $_SESSION['__old'][$scope ?? current_path()] = $data;
    }
}

if (!function_exists('clear_old')) {
    function clear_old(): void
    {
        unset($_SESSION['__old'][current_path()]);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['__csrf'])) {
            $_SESSION['__csrf'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['__csrf'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('now')) {
    function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('today')) {
    function today(): string
    {
        return date('Y-m-d');
    }
}

if (!function_exists('human_time')) {
    /**
     * 友好时间显示
     */
    function human_time(?string $datetime, string $format = 'Y-m-d H:i'): string
    {
        if (empty($datetime)) {
            return '—';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return '—';
        }
        $diff = time() - $ts;
        if ($diff >= 0 && $diff < 60) {
            return '刚刚';
        }
        if ($diff >= 60 && $diff < 3600) {
            return floor($diff / 60) . ' 分钟前';
        }
        if ($diff >= 3600 && $diff < 86400) {
            return floor($diff / 3600) . ' 小时前';
        }
        if ($diff >= 86400 && $diff < 86400 * 7) {
            return floor($diff / 86400) . ' 天前';
        }
        return date($format, $ts);
    }
}

if (!function_exists('days_since')) {
    /**
     * 距今相隔天数
     */
    function days_since(?string $datetime): ?int
    {
        if (empty($datetime)) {
            return null;
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return null;
        }
        return (int) floor((time() - $ts) / 86400);
    }
}

if (!function_exists('is_overdue')) {
    function is_overdue(?string $datetime): bool
    {
        if (empty($datetime)) {
            return false;
        }
        $ts = strtotime($datetime);
        return $ts !== false && $ts < time();
    }
}

if (!function_exists('str_limit')) {
    function str_limit(?string $value, int $limit = 40, string $end = '…'): string
    {
        $value = (string) $value;
        return mb_strlen($value, 'UTF-8') > $limit
            ? mb_substr($value, 0, $limit, 'UTF-8') . $end
            : $value;
    }
}

if (!function_exists('badge')) {
    /**
     * 渲染状态/优先级/意向标签
     */
    function badge(string $group, ?string $key, string $fallback = '—'): string
    {
        if ($key === null || $key === '') {
            return '<span class="kit-text-muted">' . e($fallback) . '</span>';
        }
        $map = config('business.' . $group, []);
        $item = $map[$key] ?? null;
        $label = is_array($item) ? ($item['label'] ?? $key) : (is_string($item) ? $item : $key);
        $tone = is_array($item) ? ($item['tone'] ?? 'neutral') : 'neutral';
        return '<span class="kit-badge kit-badge-' . e($tone) . '">' . e($label) . '</span>';
    }
}

if (!function_exists('area_label')) {
    /**
     * 号码归属地短标签，如「山东 济南」；未识别返回 null
     *
     * 直接读取客资上已落库的 province / city，不重新解析号码。
     */
    function area_label(?string $province, ?string $city = null): ?string
    {
        return \App\Support\PhoneArea::compose($province, $city);
    }
}

if (!function_exists('area_detail')) {
    /**
     * 归属地补充信息（运营商 / 区号 / 号段），用于悬停提示
     */
    function area_detail(?string $phone): ?string
    {
        $area = \App\Support\PhoneArea::lookup($phone);
        if ($area === null) {
            return null;
        }
        $parts = [];
        if (!empty($area['carrier'])) {
            $parts[] = $area['carrier'];
        }
        if (!empty($area['area_code'])) {
            $parts[] = '区号 ' . $area['area_code'];
        }
        if (!empty($area['prefix'])) {
            $parts[] = '号段 ' . substr((string) $area['prefix'], 0, 3);
        }
        return $parts ? implode(' · ', $parts) : null;
    }
}

if (!function_exists('paginate_links')) {
    function paginate_links(int $current, int $totalPages, array $query = []): string
    {
        if ($totalPages <= 1) {
            return '';
        }
        $html = '<nav class="kit-pagination">';
        $prev = max(1, $current - 1);
        $html .= $current > 1
            ? '<a href="' . e(url(current_path(), array_merge($query, ['page' => $prev]))) . '">上一页</a>'
            : '<span class="is-disabled">上一页</span>';

        $start = max(1, $current - 2);
        $end   = min($totalPages, $start + 4);
        $start = max(1, $end - 4);

        if ($start > 1) {
            $html .= '<a href="' . e(url(current_path(), array_merge($query, ['page' => 1]))) . '">1</a>';
            if ($start > 2) {
                $html .= '<span class="kit-ellipsis">…</span>';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            $html .= $i === $current
                ? '<span class="is-active">' . $i . '</span>'
                : '<a href="' . e(url(current_path(), array_merge($query, ['page' => $i]))) . '">' . $i . '</a>';
        }
        if ($end < $totalPages) {
            if ($end < $totalPages - 1) {
                $html .= '<span class="kit-ellipsis">…</span>';
            }
            $html .= '<a href="' . e(url(current_path(), array_merge($query, ['page' => $totalPages]))) . '">' . $totalPages . '</a>';
        }

        $next = min($totalPages, $current + 1);
        $html .= $current < $totalPages
            ? '<a href="' . e(url(current_path(), array_merge($query, ['page' => $next]))) . '">下一页</a>'
            : '<span class="is-disabled">下一页</span>';

        return $html . '</nav>';
    }
}

if (!function_exists('query_string')) {
    /**
     * 去除空值后的查询串，用于生成带参数的链接
     */
    function query_string(array $params): array
    {
        return array_filter($params, static function ($v) {
            return $v !== null && $v !== '';
        });
    }
}

if (!function_exists('nav_active')) {
    /**
     * 侧边栏高亮判断
     */
    function nav_active(string $prefix, ?string $current = null): string
    {
        $current = $current ?? current_path();
        if ($prefix === '/') {
            return $current === '/' ? 'is-active' : '';
        }
        return strncmp($current, $prefix, strlen($prefix)) === 0 ? 'is-active' : '';
    }
}

if (!function_exists('csv_safe_cell')) {
    /**
     * 防止 CSV 公式注入（Excel 中以 =/+/-/@/Tab/CR 开头的文本会被当成公式执行）
     */
    function csv_safe_cell($value): string
    {
        if ($value === null) {
            return '';
        }
        $str = (string) $value;
        if ($str === '') {
            return '';
        }
        $first = $str[0];
        if (in_array($first, ['=', '+', '@', "\t", "\r"], true)
            || ($first === '-' && !is_numeric($str))) {
            return "'" . $str;
        }
        return $str;
    }
}

if (!function_exists('csv_download')) {
    /**
     * 以 CSV 形式输出下载（含 BOM，Excel 可直接打开）
     */
    function csv_download(string $filename, array $headers, array $rows): void
    {
        $safeName = preg_replace('/[\r\n"\\\\\/]+/', '_', $filename) ?: 'export.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map('csv_safe_cell', $row), ',', '"', '');
        }
        fclose($out);
        exit;
    }
}

if (!function_exists('mask_phone')) {
    /**
     * 手机号脱敏显示（开启防飞单脱敏且当前用户非管理员/无导出权限时脱敏）
     */
    function mask_phone(?string $phone, bool $force = false): string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return '';
        }
        $enabled = $force || ((int) config('business.mask_phone', 0) === 1
            && !\App\Support\Acl::isSuperAdmin()
            && !\App\Support\Acl::can('data.all'));
        if (!$enabled) {
            return $raw;
        }
        if (preg_match('/^(\d{3})\d{4}(\d{4})$/', $raw, $m)) {
            return $m[1] . '****' . $m[2];
        }
        $len = strlen($raw);
        if ($len >= 7) {
            return substr($raw, 0, 3) . '****' . substr($raw, -2);
        }
        return '****';
    }
}

if (!function_exists('db')) {
    function db(): PDO
    {
        return Database::pdo();
    }
}
