<?php

namespace App\Support;

/**
 * 轻量结构维护：列存在性检查、增量加列、索引补齐
 *
 * 项目没有引入迁移框架，这里只保留「只增不改」的最小能力：
 *   1. Schema::ensure*()  在引导阶段补上缺失的列与索引（幂等，可重复执行）；
 *   2. bin/upgrade.php    显式执行历史数据回填。
 * 只加列不删改，因此对已有数据的升级是安全的。
 */
class Schema
{
    /** 进程内的列清单缓存：[表名 => [列名, ...]] */
    private static array $columnCache = [];

    /**
     * 数据表的列名清单，表不存在时返回空数组
     *
     * @return array<int,string>
     */
    public static function columns(string $table): array
    {
        if (isset(self::$columnCache[$table])) {
            return self::$columnCache[$table];
        }

        $columns = [];
        try {
            if (self::driver() === 'mysql') {
                $rows = Database::all(
                    'SELECT column_name AS name FROM information_schema.columns
                     WHERE table_schema = DATABASE() AND table_name = ?',
                    [$table]
                );
            } else {
                $rows = Database::all('PRAGMA table_info(' . $table . ')');
            }
            foreach ($rows as $row) {
                if (!empty($row['name'])) {
                    $columns[] = (string) $row['name'];
                }
            }
        } catch (\Throwable $e) {
            $columns = [];
        }

        return self::$columnCache[$table] = $columns;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return in_array($column, self::columns($table), true);
    }

    /**
     * 补齐缺失的列
     *
     * @param array<string,array{0:string,1:string}> $columns 列名 => [SQLite 类型, MySQL 类型]
     */
    public static function ensureColumns(string $table, array $columns): array
    {
        $existing = self::columns($table);
        if (!$existing) {
            return [];   // 表尚未创建（未安装），交给安装流程
        }

        $added = [];
        foreach ($columns as $name => [$sqliteType, $mysqlType]) {
            if (in_array($name, $existing, true)) {
                continue;
            }
            $type = self::driver() === 'mysql' ? $mysqlType : $sqliteType;
            try {
                Database::pdo()->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $name . ' ' . $type);
                $added[] = $name;
                self::$columnCache[$table][] = $name;
            } catch (\Throwable $e) {
                // 并发升级时另一个进程可能已补上，重新读取一次即可
                self::$columnCache[$table] = [];
                if (!self::hasColumn($table, $name)) {
                    throw $e;
                }
            }
        }

        return $added;
    }

    /**
     * 补齐缺失的索引（索引名已存在则跳过）
     *
     * @param array<string,string> $indexes 索引名 => 列（可多列逗号分隔）
     */
    public static function ensureIndexes(string $table, array $indexes): array
    {
        $added = [];
        foreach ($indexes as $name => $columnList) {
            if (self::hasIndex($table, $name)) {
                continue;
            }
            try {
                Database::pdo()->exec('CREATE INDEX ' . $name . ' ON ' . $table . ' (' . $columnList . ')');
                $added[] = $name;
            } catch (\Throwable $e) {
                // 已存在或表不支持时忽略，不影响功能
            }
        }
        return $added;
    }

    public static function hasIndex(string $table, string $index): bool
    {
        try {
            if (self::driver() === 'mysql') {
                $count = (int) Database::value(
                    'SELECT COUNT(*) FROM information_schema.statistics
                     WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                    [$table, $index],
                    0
                );
            } else {
                $count = (int) Database::value(
                    "SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = ?",
                    [$index],
                    0
                );
            }
            return $count > 0;
        } catch (\Throwable $e) {
            return true;   // 无法判断时按「已存在」处理，避免重复建索引报错
        }
    }

    /**
     * 客资表新增「号码归属地」列
     *
     * 引导阶段调用，保证升级到此版本后无需手工执行 SQL 也能正常读写。
     * 历史数据的回填由 bin/upgrade.php 负责（可能涉及全表扫描，不放在请求周期里）。
     */
    public static function ensureCustomerArea(): void
    {
        if (!self::columns('customers')) {
            return;   // 尚未安装
        }
        self::ensureColumns('customers', [
            'phone_province' => ['TEXT', 'VARCHAR(30) DEFAULT NULL'],
            'phone_city'     => ['TEXT', 'VARCHAR(50) DEFAULT NULL'],
        ]);
        self::ensureIndexes('customers', [
            'idx_customers_phone_province' => 'phone_province',
            'idx_customers_phone_city'     => 'phone_city',
        ]);
    }

    /**
     * 客资表业务扩展列：成交金额 + 手机号索引（查重）
     *
     * 与 ensureCustomerArea 一样只加列 / 加索引，历史数据不受影响。
     */
    public static function ensureCustomerBusiness(): void
    {
        if (!self::columns('customers')) {
            return;   // 尚未安装
        }
        self::ensureColumns('customers', [
            'deal_amount' => ['NUMERIC', 'DECIMAL(12,2) DEFAULT NULL'],
        ]);
        self::ensureIndexes('customers', [
            'idx_customers_phone' => 'phone',
        ]);
    }

    /**
     * 员工表新增 API Token 列（小程序 / 外部系统鉴权用）
     */
    public static function ensureUserApiToken(): void
    {
        if (!self::columns('users')) {
            return;   // 尚未安装
        }
        self::ensureColumns('users', [
            'api_token' => ['TEXT', 'VARCHAR(64) DEFAULT NULL'],
        ]);
        self::ensureIndexes('users', [
            'idx_users_api_token' => 'api_token',
        ]);
    }

    private static function driver(): string
    {
        return (string) config('database.driver', 'sqlite');
    }
}
