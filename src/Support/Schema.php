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

    /**
     * 员工 API Token 表（支持同一账号多设备同时在线）
     *
     * 历史版本把 token 存在 users.api_token（单设备），此处幂等建表，
     * 并把存量 token 一次性迁移过来（30 天有效期从现在起算）。
     */
    public static function ensureUserTokensTable(): void
    {
        if (!self::columns('users')) {
            return;   // 尚未安装
        }

        $now = date('Y-m-d H:i:s');
        $expires = date('Y-m-d H:i:s', time() + 30 * 86400);
        if (self::driver() === 'mysql') {
            $sql = 'CREATE TABLE IF NOT EXISTS user_tokens (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                token VARCHAR(64) NOT NULL,
                client VARCHAR(120) DEFAULT NULL,
                created_at DATETIME DEFAULT NULL,
                last_used_at DATETIME DEFAULT NULL,
                expires_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uk_user_tokens_token (token),
                KEY idx_user_tokens_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        } else {
            $sql = 'CREATE TABLE IF NOT EXISTS user_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                token TEXT NOT NULL,
                client TEXT,
                created_at TEXT,
                last_used_at TEXT,
                expires_at TEXT
            )';
        }
        try {
            Database::pdo()->exec($sql);
        } catch (\Throwable $e) {
            return;   // 并发建表等场景忽略，下个请求重试
        }

        // 存量单设备 token 迁移（NOT EXISTS 保证幂等）
        try {
            $count = (int) Database::value(
                'SELECT COUNT(*) FROM user_tokens',
                [],
                0
            );
            if ($count === 0) {
                Database::run(
                    'INSERT INTO user_tokens (user_id, token, client, created_at, expires_at)
                     SELECT id, api_token, ?, ?, ?
                     FROM users
                     WHERE api_token IS NOT NULL AND api_token <> \'\'
                       AND NOT EXISTS (SELECT 1 FROM user_tokens ut WHERE ut.token = users.api_token)',
                    ['迁移', $now, $expires]
                );
            }
        } catch (\Throwable $e) {
            // 迁移失败不影响新逻辑
        }
    }

    /**
     * 系统参数表（键值对）：老版本升级时幂等补建
     */
    public static function ensureSettingsTable(): void
    {
        if (!self::columns('users')) {
            return;   // 尚未安装
        }

        $sql = self::driver() === 'mysql'
            ? 'CREATE TABLE IF NOT EXISTS settings (
                skey VARCHAR(100) NOT NULL,
                svalue TEXT NOT NULL,
                updated_by INT UNSIGNED DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (skey)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            : 'CREATE TABLE IF NOT EXISTS settings (
                skey TEXT PRIMARY KEY,
                svalue TEXT NOT NULL,
                updated_by INTEGER,
                updated_at TEXT
            )';
        try {
            Database::pdo()->exec($sql);
        } catch (\Throwable $e) {
            // 并发建表等场景忽略，下个请求重试
        }
    }

    /**
     * 通话录音表（App 端上传 + AI 分析）
     *
     * 与 settings 表一样采用幂等建表，老版本升级时自动补建。
     */
    public static function ensureCallRecordingsTable(): void
    {
        if (!self::columns('users')) {
            return;   // 尚未安装
        }

        $sql = self::driver() === 'mysql'
            ? 'CREATE TABLE IF NOT EXISTS call_recordings (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                customer_id INT UNSIGNED DEFAULT NULL,
                user_id INT UNSIGNED NOT NULL,
                call_id VARCHAR(120) DEFAULT NULL,
                phone VARCHAR(30) DEFAULT NULL,
                direction VARCHAR(20) NOT NULL DEFAULT \'outbound\',
                call_time DATETIME NOT NULL,
                duration INT NOT NULL DEFAULT 0,
                file_path TEXT NOT NULL,
                file_size INT NOT NULL DEFAULT 0,
                mime_type VARCHAR(120) DEFAULT NULL,
                transcript TEXT,
                analysis TEXT,
                status VARCHAR(20) NOT NULL DEFAULT \'pending\',
                error TEXT,
                followup_id INT UNSIGNED DEFAULT NULL,
                created_at DATETIME DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_call_recordings_customer (customer_id),
                KEY idx_call_recordings_user (user_id),
                KEY idx_call_recordings_status (status),
                KEY idx_call_recordings_phone (phone),
                KEY idx_call_recordings_call_id (call_id),
                KEY idx_call_recordings_time (call_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            : 'CREATE TABLE IF NOT EXISTS call_recordings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER,
                user_id INTEGER NOT NULL,
                call_id TEXT,
                phone TEXT,
                direction TEXT NOT NULL DEFAULT \'outbound\',
                call_time TEXT NOT NULL,
                duration INTEGER NOT NULL DEFAULT 0,
                file_path TEXT NOT NULL,
                file_size INTEGER NOT NULL DEFAULT 0,
                mime_type TEXT,
                transcript TEXT,
                analysis TEXT,
                status TEXT NOT NULL DEFAULT \'pending\',
                error TEXT,
                followup_id INTEGER,
                created_at TEXT,
                updated_at TEXT
            )';

        try {
            Database::pdo()->exec($sql);
            self::ensureIndexes('call_recordings', [
                'idx_call_recordings_customer' => 'customer_id',
                'idx_call_recordings_user'     => 'user_id',
                'idx_call_recordings_status'   => 'status',
                'idx_call_recordings_phone'    => 'phone',
                'idx_call_recordings_call_id'  => 'call_id',
                'idx_call_recordings_time'     => 'call_time',
            ]);
        } catch (\Throwable $e) {
            // 并发建表等场景忽略，下个请求重试
        }
    }

    /**
     * 登录日志表（成功 / 失败、Web / App、IP、设备信息）
     */
    public static function ensureLoginLogsTable(): void
    {
        if (!self::columns('users')) {
            return;
        }

        $sql = self::driver() === 'mysql'
            ? 'CREATE TABLE IF NOT EXISTS login_logs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED DEFAULT NULL,
                username VARCHAR(120) DEFAULT NULL,
                channel VARCHAR(20) DEFAULT NULL,
                success TINYINT NOT NULL DEFAULT 0,
                reason TEXT,
                ip VARCHAR(64) DEFAULT NULL,
                user_agent TEXT,
                created_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_login_logs_username (username),
                KEY idx_login_logs_channel (channel),
                KEY idx_login_logs_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            : 'CREATE TABLE IF NOT EXISTS login_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                username TEXT,
                channel TEXT,
                success INTEGER NOT NULL DEFAULT 0,
                reason TEXT,
                ip TEXT,
                user_agent TEXT,
                created_at TEXT
            )';

        try {
            Database::pdo()->exec($sql);
            self::ensureIndexes('login_logs', [
                'idx_login_logs_username' => 'username',
                'idx_login_logs_channel'  => 'channel',
                'idx_login_logs_created'  => 'created_at',
            ]);
        } catch (\Throwable $e) {
            // 并发建表等场景忽略
        }
    }

    /**
     * 产品与合同模块表（products / contracts / contract_items）
     */
    public static function ensureProductsAndContractsTables(): void
    {
        $isMysql = self::driver() === 'mysql';
        $sqls = $isMysql ? [
            'CREATE TABLE IF NOT EXISTS products (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL,
                code VARCHAR(60) DEFAULT NULL,
                category VARCHAR(60) DEFAULT NULL,
                unit VARCHAR(20) DEFAULT "套",
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                status TINYINT NOT NULL DEFAULT 1,
                description TEXT,
                created_by INT UNSIGNED DEFAULT NULL,
                created_at DATETIME DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_products_status (status),
                KEY idx_products_category (category)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS contracts (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                contract_no VARCHAR(60) NOT NULL,
                title VARCHAR(160) NOT NULL,
                customer_id INT UNSIGNED DEFAULT NULL,
                owner_id INT UNSIGNED DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT "draft",
                total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                sign_date DATE DEFAULT NULL,
                start_date DATE DEFAULT NULL,
                end_date DATE DEFAULT NULL,
                remark TEXT,
                created_by INT UNSIGNED DEFAULT NULL,
                created_at DATETIME DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uk_contracts_no (contract_no),
                KEY idx_contracts_customer (customer_id),
                KEY idx_contracts_owner (owner_id),
                KEY idx_contracts_status (status),
                KEY idx_contracts_end_date (end_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS contract_items (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                contract_id INT UNSIGNED NOT NULL,
                product_id INT UNSIGNED DEFAULT NULL,
                product_name VARCHAR(120) NOT NULL,
                unit VARCHAR(20) DEFAULT "套",
                unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                PRIMARY KEY (id),
                KEY idx_contract_items_contract (contract_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        ] : [
            'CREATE TABLE IF NOT EXISTS products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                code TEXT,
                category TEXT,
                unit TEXT DEFAULT "套",
                price NUMERIC NOT NULL DEFAULT 0,
                status INTEGER NOT NULL DEFAULT 1,
                description TEXT,
                created_by INTEGER,
                created_at TEXT,
                updated_at TEXT
            )',
            'CREATE TABLE IF NOT EXISTS contracts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                contract_no TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                customer_id INTEGER,
                owner_id INTEGER,
                status TEXT NOT NULL DEFAULT "draft",
                total_amount NUMERIC NOT NULL DEFAULT 0,
                paid_amount NUMERIC NOT NULL DEFAULT 0,
                sign_date TEXT,
                start_date TEXT,
                end_date TEXT,
                remark TEXT,
                created_by INTEGER,
                created_at TEXT,
                updated_at TEXT
            )',
            'CREATE TABLE IF NOT EXISTS contract_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                contract_id INTEGER NOT NULL,
                product_id INTEGER,
                product_name TEXT NOT NULL,
                unit TEXT DEFAULT "套",
                unit_price NUMERIC NOT NULL DEFAULT 0,
                quantity NUMERIC NOT NULL DEFAULT 1,
                amount NUMERIC NOT NULL DEFAULT 0
            )',
        ];

        try {
            $pdo = Database::pdo();
            foreach ($sqls as $sql) {
                $pdo->exec($sql);
            }
            self::ensureIndexes('products', ['idx_products_status' => 'status', 'idx_products_category' => 'category']);
            self::ensureIndexes('contracts', ['idx_contracts_customer' => 'customer_id', 'idx_contracts_owner' => 'owner_id', 'idx_contracts_status' => 'status', 'idx_contracts_end_date' => 'end_date']);
            self::ensureIndexes('contract_items', ['idx_contract_items_contract' => 'contract_id']);
        } catch (\Throwable $e) {
            // 并发建表等场景忽略
        }
    }

    /**
     * 自定义字段定义表与客户自定义字段值表（全行业通用）
     */
    public static function ensureCustomFieldsTables(): void
    {
        if (!self::columns('users')) {
            return;
        }

        $sqls = self::driver() === 'mysql' ? [
            'CREATE TABLE IF NOT EXISTS custom_fields (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                field_key VARCHAR(64) NOT NULL,
                label VARCHAR(80) NOT NULL,
                field_type VARCHAR(20) NOT NULL DEFAULT \'text\',
                options TEXT,
                placeholder VARCHAR(160) DEFAULT NULL,
                is_required TINYINT NOT NULL DEFAULT 0,
                show_in_list TINYINT NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                status TINYINT NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uk_custom_fields_key (field_key),
                KEY idx_custom_fields_status (status, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS customer_custom_values (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                customer_id INT UNSIGNED NOT NULL,
                field_id INT UNSIGNED NOT NULL,
                value TEXT,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uk_customer_field (customer_id, field_id),
                KEY idx_customer_custom_values_customer (customer_id),
                KEY idx_customer_custom_values_field (field_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        ] : [
            'CREATE TABLE IF NOT EXISTS custom_fields (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                field_key TEXT NOT NULL UNIQUE,
                label TEXT NOT NULL,
                field_type TEXT NOT NULL DEFAULT \'text\',
                options TEXT,
                placeholder TEXT,
                is_required INTEGER NOT NULL DEFAULT 0,
                show_in_list INTEGER NOT NULL DEFAULT 0,
                sort_order INTEGER NOT NULL DEFAULT 0,
                status INTEGER NOT NULL DEFAULT 1,
                created_at TEXT,
                updated_at TEXT
            )',
            'CREATE TABLE IF NOT EXISTS customer_custom_values (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                field_id INTEGER NOT NULL,
                value TEXT,
                updated_at TEXT,
                UNIQUE (customer_id, field_id)
            )',
        ];

        try {
            $pdo = Database::pdo();
            foreach ($sqls as $sql) {
                $pdo->exec($sql);
            }
            self::ensureIndexes('custom_fields', ['idx_custom_fields_status' => 'status, sort_order']);
            self::ensureIndexes('customer_custom_values', [
                'idx_customer_custom_values_customer' => 'customer_id',
                'idx_customer_custom_values_field'    => 'field_id',
            ]);
        } catch (\Throwable $e) {
            // 并发建表等场景忽略
        }
    }

    private static function driver(): string
    {
        return (string) config('database.driver', 'sqlite');
    }
}
