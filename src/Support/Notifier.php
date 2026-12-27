<?php

namespace App\Support;

/**
 * 轻量群机器人推送（企业微信 / 钉钉 / 飞书），零外部依赖
 *
 * 配置项（均在后台「系统参数」设置）：
 *   notify_webhook_url  ：机器人 Webhook 地址（留空表示不推送）
 *   notify_webhook_type ：auto | wecom | dingtalk | feishu
 */
class Notifier
{
    public static function isEnabled(): bool
    {
        return trim((string) Setting::get('notify_webhook_url', '')) !== '';
    }

    public static function send(string $title, string $content): bool
    {
        $url = trim((string) Setting::get('notify_webhook_url', ''));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return false;
        }

        $type = self::detectType($url, (string) Setting::get('notify_webhook_type', 'auto'));
        $text = "【{$title}】\n" . trim($content);

        if ($type === 'dingtalk') {
            $payload = [
                'msgtype'  => 'markdown',
                'markdown' => [
                    'title' => $title,
                    'text'  => "### {$title}\n\n" . trim($content),
                ],
            ];
        } elseif ($type === 'feishu') {
            $payload = [
                'msg_type' => 'text',
                'content'  => ['text' => $text],
            ];
        } else {
            // 默认企业微信（wecom）
            $payload = [
                'msgtype'  => 'text',
                'text'     => ['content' => $text],
            ];
        }

        return self::postJson($url, $payload);
    }

    public static function detectType(string $url, string $configured = 'auto'): string
    {
        $configured = strtolower(trim($configured));
        if (in_array($configured, ['wecom', 'dingtalk', 'feishu'], true)) {
            return $configured;
        }
        $low = strtolower($url);
        if (str_contains($low, 'dingtalk.com')) {
            return 'dingtalk';
        }
        if (str_contains($low, 'feishu.cn') || str_contains($low, 'larksuite.com')) {
            return 'feishu';
        }
        return 'wecom';
    }

    private static function postJson(string $url, array $payload): bool
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $json,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=UTF-8'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 4,
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $code >= 200 && $code < 300;
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json; charset=UTF-8\r\n",
                'content'       => $json,
                'timeout'       => 4,
                'ignore_errors' => true,
            ],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        return $res !== false;
    }
}
