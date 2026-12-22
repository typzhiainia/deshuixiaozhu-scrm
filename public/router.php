<?php
/**
 * PHP 内置服务器路由脚本
 * 用法：php -S 0.0.0.0:8000 -t public public/router.php
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

if ($path !== '/') {
    // 交给内置服务器直接返回静态文件
    if (is_file($file)) {
        return false;
    }
    // 带 index.html 的目录（如 /ui-kit/ 组件预览页）同样直接返回
    if (is_dir($file) && is_file(rtrim($file, '/') . '/index.html')) {
        return false;
    }
}

require __DIR__ . '/index.php';
