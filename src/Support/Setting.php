<?php

namespace App\Support;

/**
 * 系统参数：管理员后台可调整的业务规则，存于 settings 键值表
 *
 * 读取优先级：settings 表 > config/config.php 默认值。
 * 引导阶段调用 applyToConfig() 把表内参数合并进全局配置，
 * 业务代码继续通过 config('business.xxx') 读取，无需感知存储位置。
 */
class Setting
{
    /** 可通过后台调整的数值参数及校验范围 [键 => [最小值, 最大值]] */
    public const EDITABLE = [
        'auto_recycle_days'    => [1, 365],
        'claim_limit_per_day'  => [1, 99],
        'first_follow_minutes' => [0, 10080],   // 0 = 关闭，>0 新线索超时未首呼自动回收
        'valid_call_seconds'   => [10, 600],    // 有效通话时长阈值（秒）
        'mask_phone'           => [0, 1],       // 1 = 对普通销售脱敏显示手机号
    ];

    /** 文本类系统参数（质检词库 / 自动分配 / Webhook / 群机器人） */
    public const TEXT_KEYS = [
        'qc_sensitive_words',   // 敏感词（逗号分隔），命中推送预警
        'qc_intent_words',      // 意向词（逗号分隔），命中自动打标签
        'auto_assign_mode',     // off | round_robin | least_load | region
        'auto_assign_users',    // 参与自动分配的员工 ID（逗号分隔，空=全部可分配销售）
        'webhook_secret',       // 外部线索接收 Webhook 密钥（空=关闭）
        'notify_webhook_url',   // 群机器人 Webhook 地址（企微/钉钉/飞书）
        'notify_webhook_type',  // auto | wecom | dingtalk | feishu
    ];

    /** 进程内缓存：[键 => 值] */
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $rows = Database::all('SELECT skey, svalue FROM settings');
        } catch (\Throwable $e) {
            return self::$cache = [];
        }
        return self::$cache = array_column($rows, 'svalue', 'skey');
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::$cache !== null ? (self::$cache[$key] ?? $default) : (self::all()[$key] ?? $default);
    }

    public static function set(string $key, string $value, ?int $operatorId = null): void
    {
        $driver = (string) config('database.driver', 'sqlite');
        $now = now();

        if ($driver === 'mysql') {
            Database::run(
                'INSERT INTO settings (skey, svalue, updated_by, updated_at)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE svalue = VALUES(svalue), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$key, $value, $operatorId, $now]
            );
        } else {
            Database::run(
                'INSERT INTO settings (skey, svalue, updated_by, updated_at)
                 VALUES (?, ?, ?, ?)
                 ON CONFLICT(skey) DO UPDATE SET svalue = excluded.svalue, updated_by = excluded.updated_by, updated_at = excluded.updated_at',
                [$key, $value, $operatorId, $now]
            );
        }

        self::$cache = null;
    }

    /**
     * 把 settings 表中的参数合并进全局配置（引导阶段调用）
     */
    public static function applyToConfig(): void
    {
        if (!isset($GLOBALS['config']['business'])) {
            $GLOBALS['config']['business'] = [];
        }
        foreach (array_keys(self::EDITABLE) as $key) {
            $value = self::get($key);
            if ($value === null || $value === '') {
                continue;
            }
            $GLOBALS['config']['business'][$key] = (int) $value;
        }
        foreach (self::TEXT_KEYS as $key) {
            $value = self::get($key);
            if ($value !== null) {
                $GLOBALS['config']['business'][$key] = $value;
            }
        }
        if (class_exists(\App\Services\AdPlatformService::class)) {
            foreach (\App\Services\AdPlatformService::settingKeys() as $key) {
                $value = self::get($key);
                if ($value !== null) {
                    $GLOBALS['config']['business'][$key] = $value;
                }
            }
        }
    }
}
