<?php
/**
 * 应用引导：常量、自动加载、配置、时区、辅助函数
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

if (!defined('APP_START')) {
    define('APP_START', microtime(true));
}

// ---- PSR-4 自动加载（App\ => src/） ----
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = BASE_PATH . '/src/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// ---- 辅助函数 ----
require BASE_PATH . '/src/Support/helpers.php';

// ---- 配置 ----
$GLOBALS['config'] = require BASE_PATH . '/config/config.php';
$localConfigFile = BASE_PATH . '/config/config.local.php';
if (is_file($localConfigFile)) {
    $localConfig = require $localConfigFile;
    if (is_array($localConfig)) {
        $GLOBALS['config'] = array_replace_recursive($GLOBALS['config'], $localConfig);
    }
}
$GLOBALS['permission_groups'] = require BASE_PATH . '/config/permissions.php';

date_default_timezone_set((string) config('app.timezone', 'Asia/Shanghai'));

if (!is_dir(BASE_PATH . '/storage')) {
    @mkdir(BASE_PATH . '/storage', 0775, true);
}

// ---- 结构自愈：老版本升级后补上缺失的列与索引（只加列，不删改） ----
// 历史数据的回填（如号码归属地）放在 bin/upgrade.php，避免请求周期内全表扫描
App\Support\Schema::ensureCustomerArea();
App\Support\Schema::ensureCustomerBusiness();
App\Support\Schema::ensureUserApiToken();
App\Support\Schema::ensureUserTokensTable();
App\Support\Schema::ensureSettingsTable();
App\Support\Schema::ensureCallRecordingsTable();
App\Support\Schema::ensureLoginLogsTable();
App\Support\Schema::ensureProductsAndContractsTables();
App\Support\Schema::ensureCustomFieldsTables();

// 管理员在「系统参数」页保存的业务规则覆盖配置文件默认值
App\Support\Setting::applyToConfig();

// 错误显示
if (config('app.debug')) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED);
    ini_set('display_errors', '0');
}
