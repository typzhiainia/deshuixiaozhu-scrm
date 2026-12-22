<?php

namespace App\Support;

/**
 * 极简路由：支持 /customers/{id}/edit 形式
 */
class Router
{
    private array $routes = [
        'GET'  => [],
        'POST' => [],
    ];

    public function get(string $pattern, $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    private function add(string $method, string $pattern, $handler): void
    {
        $this->routes[$method][] = ['pattern' => $pattern, 'handler' => $handler];
    }

    public function dispatch(?string $method = null, ?string $path = null): void
    {
        $method = strtoupper($method ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        $path = $path ?? current_path();
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        foreach ($this->routes[$method] ?? [] as $route) {
            $regex = $this->toRegex($route['pattern']);
            if (preg_match($regex, $path, $matches)) {
                array_shift($matches);
                $params = array_map(static function ($value) {
                    return urldecode((string) $value);
                }, $matches);
                $this->invoke($route['handler'], $params);
                return;
            }
        }

        abort(404, '请求的地址 ' . e($path) . ' 不存在。');
    }

    private function toRegex(string $pattern): string
    {
        if ($pattern !== '/') {
            $pattern = rtrim($pattern, '/');
        }
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '([^/]+)', $pattern);
        return '#^' . $regex . '$#';
    }

    private function invoke($handler, array $params): void
    {
        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            $controller = new $class();
            $controller->{$method}(...$params);
            return;
        }
        if (is_callable($handler)) {
            call_user_func_array($handler, $params);
            return;
        }
        throw new \RuntimeException('路由处理器不可用');
    }
}
