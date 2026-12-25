#!/usr/bin/env php
<?php
/**
 * 自动化测试套件（零外部依赖，使用独立临时 SQLite 库，运行结束自动清理）
 *
 * 用法：
 *   php tests/run.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("仅支持命令行运行\n");
}

$basePath = dirname(__DIR__);
define('BASE_PATH', $basePath);

$tmpDir = sys_get_temp_dir() . '/scrm_test_' . getmypid() . '_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0775, true);
$tmpDb = $tmpDir . '/test.sqlite';
$tmpRecDir = $tmpDir . '/recordings';
mkdir($tmpRecDir, 0775, true);

register_shutdown_function(static function () use ($tmpDir): void {
    $rm = static function (string $dir) use (&$rm): void {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $rm($path) : @unlink($path);
        }
        @rmdir($dir);
    };
    $rm($tmpDir);
});

require $basePath . '/src/bootstrap.php';

// 指向隔离的临时数据库与录音目录
$GLOBALS['config']['database']['driver'] = 'sqlite';
$GLOBALS['config']['database']['sqlite']['path'] = $tmpDb;
$GLOBALS['config']['recordings']['storage_dir'] = $tmpRecDir;
$GLOBALS['config']['recordings']['ai']['llm']['driver'] = 'mock';
\App\Support\Database::reset();

use App\Models\CallRecording;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\User;
use App\Services\CustomerImportService;
use App\Services\CustomerService;
use App\Services\RecordingService;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;
use App\Support\Installer;

$passed = 0;
$failed = 0;
$failures = [];

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new \RuntimeException($message);
    }
};

$assertThrows = static function (callable $fn, string $expectedSubstr, string $label): void {
    try {
        $fn();
    } catch (\Throwable $e) {
        if ($expectedSubstr !== '' && !str_contains($e->getMessage(), $expectedSubstr)) {
            throw new \RuntimeException("{$label}：异常信息不匹配，实际为「{$e->getMessage()}」");
        }
        return;
    }
    throw new \RuntimeException("{$label}：预期抛出异常但未抛出");
};

$test = static function (string $name, callable $fn) use (&$passed, &$failed, &$failures): void {
    try {
        $fn();
        $passed++;
        echo "  PASS  {$name}\n";
    } catch (\Throwable $e) {
        $failed++;
        $failures[] = "{$name}: {$e->getMessage()}";
        echo "  FAIL  {$name} -> {$e->getMessage()}\n";
    }
};

echo "=== 1. 安装与基础架构 ===\n";

$test('Installer::install 创建完整表结构（含 user_tokens）与演示数据', static function () use ($assert): void {
    $logs = Installer::install([
        'admin_username' => 'admin',
        'admin_password' => 'admin123',
        'admin_name'     => '系统管理员',
        'demo'           => true,
    ]);
    $assert(count($logs) >= 3, '安装日志条目不足');
    $assert(Installer::isInstalled(), '安装后 isInstalled() 应返回 true');
    $assert(Database::tableExists('user_tokens'), 'schema 应直接创建 user_tokens 表');
    $assert(Database::tableExists('call_recordings'), 'schema 应创建 call_recordings 表');
    $assert(Database::tableExists('login_logs'), 'schema 应创建 login_logs 表');
    $assert(Database::tableExists('settings'), 'schema 应创建 settings 表');
});

$admin     = User::findByUsername('admin');
$manager01 = User::findByUsername('manager01');
$manager02 = User::findByUsername('manager02');
$sales01   = User::findByUsername('sales01');
$sales02   = User::findByUsername('sales02');

echo "\n=== 2. 认证、无状态 Token 与安全辅助函数 ===\n";

$test('Auth::attempt(startSession: false) 不污染 Session 且记录登录日志', static function () use ($assert, $admin): void {
    $_SESSION = [];
    $err = Auth::attempt('admin', 'admin123', 'api', false);
    $assert($err === null, '正确密码应登录成功');
    $assert(empty($_SESSION['uid']), '无状态登录不应写入 $_SESSION[uid]');
    $assert(Auth::id() === (int) $admin['id'], 'Auth::id() 应返回已绑定用户');

    $log = Database::one("SELECT * FROM login_logs WHERE username = 'admin' AND channel = 'api' ORDER BY id DESC LIMIT 1");
    $assert($log !== null && (int) $log['success'] === 1, '应写入 API 登录成功日志');
});

$test('Auth::updatePassword 吊销其他设备的 API Token 并保留当前 Token', static function () use ($assert, $sales01): void {
    $uid = (int) $sales01['id'];
    Database::insert('user_tokens', [
        'user_id' => $uid, 'token' => 'tok_keep_1', 'client' => 'dev1',
        'created_at' => now(), 'last_used_at' => now(), 'expires_at' => date('Y-m-d H:i:s', time() + 86400),
    ]);
    Database::insert('user_tokens', [
        'user_id' => $uid, 'token' => 'tok_old_2', 'client' => 'dev2',
        'created_at' => now(), 'last_used_at' => now(), 'expires_at' => date('Y-m-d H:i:s', time() + 86400),
    ]);

    Auth::updatePassword($uid, '654321', 'tok_keep_1');
    $kept = Database::one('SELECT * FROM user_tokens WHERE token = ?', ['tok_keep_1']);
    $revoked = Database::one('SELECT * FROM user_tokens WHERE token = ?', ['tok_old_2']);
    $assert($kept !== null, '当前设备 token 应保留');
    $assert($revoked === null, '其他设备 token 应被吊销');

    // 恢复密码供后续测试
    Auth::updatePassword($uid, '123456');
    $assert(Database::one('SELECT * FROM user_tokens WHERE user_id = ?', [$uid]) === null, '全量改密应清空全部 token');
});

$test('csv_safe_cell 拦截公式注入且保留合法负数与普通文本', static function () use ($assert): void {
    $assert(csv_safe_cell('=CMD()') === "'=CMD()", '= 开头应加单引号');
    $assert(csv_safe_cell('+1+2') === "'+1+2", '+ 开头应加单引号');
    $assert(csv_safe_cell('@SUM(A1)') === "'@SUM(A1)", '@ 开头应加单引号');
    $assert(csv_safe_cell('-cmd') === "'-cmd", '非数字 - 开头应加单引号');
    $assert(csv_safe_cell('-123.45') === '-123.45', '合法负数不应被改写');
    $assert(csv_safe_cell('正常文本') === '正常文本', '普通文本应原样返回');
});

$test('is_ajax 对 /api/* 路径始终返回 true', static function () use ($assert): void {
    $GLOBALS['__current_path'] = '/api/customers';
    $_SERVER['HTTP_ACCEPT'] = '*/*';
    $_SERVER['HTTP_X_REQUESTED_WITH'] = '';
    $assert(is_ajax() === true, '/api/* 应视为 JSON 请求');
    $GLOBALS['__current_path'] = '/customers';
    $assert(is_ajax() === false, '普通 Web 页面不应误判为 AJAX');
    unset($GLOBALS['__current_path']);
});

echo "\n=== 3. 权限隔离与历史 Bug 回归 ===\n";

$test('User::paginate 与 User::loadStats 在 SCOPE_DEPT / SCOPE_SELF 下不崩溃且严格隔离', static function () use ($assert, $manager01, $sales01): void {
    Auth::actingAs((int) $manager01['id']);
    $res = User::paginate([], 1, 50);
    $assert($res['total'] > 0, '部门主管应能查询本部门员工');
    foreach ($res['items'] as $u) {
        $assert((int) $u['department_id'] === (int) $manager01['department_id'], '部门主管不应看到其他部门员工');
    }
    foreach (User::loadStats() as $stat) {
        $assert((int) $stat['department_id'] === (int) $manager01['department_id'], 'loadStats 应按部门隔离');
    }

    Auth::actingAs((int) $sales01['id']);
    $selfStats = User::loadStats();
    $assert(count($selfStats) === 1 && (int) $selfStats[0]['id'] === (int) $sales01['id'], '普通销售 loadStats 只能看到本人');
});

$test('Customer::stalledList 与 scope=stalled 严格遵循数据范围与豁免状态', static function () use ($assert, $admin, $sales01, $sales02): void {
    $oldTime = date('Y-m-d H:i:s', time() - 30 * 86400);
    Auth::actingAs((int) $admin['id']);

    $c1 = CustomerService::create(['name' => '销售1超期客', 'phone' => '13800110001', 'assigned_to' => (int) $sales01['id'], 'status' => 'following']);
    $c2 = CustomerService::create(['name' => '销售2超期客', 'phone' => '13800110002', 'assigned_to' => (int) $sales02['id'], 'status' => 'following']);
    $cDeal = CustomerService::create(['name' => '已成交不回收', 'phone' => '13800110003', 'assigned_to' => (int) $sales01['id'], 'status' => 'deal', 'deal_amount' => 999]);
    Database::run('UPDATE customers SET assigned_at = ?, last_follow_at = NULL WHERE id IN (?, ?, ?)', [$oldTime, $c1, $c2, $cDeal]);

    Auth::actingAs((int) $sales01['id']);
    $stalledSelf = Customer::stalledList(15, 500);
    $idsSelf = array_map('intval', array_column($stalledSelf, 'id'));
    $assert(in_array($c1, $idsSelf, true), '销售1应看到自己超期客资');
    $assert(!in_array($c2, $idsSelf, true), '销售1不应看到销售2的超期客资');
    $assert(!in_array($cDeal, $idsSelf, true), '已成交客资不应进入超期列表');

    $pageStalled = Customer::paginate(['scope' => 'stalled'], 1, 500);
    $pageIds = array_map('intval', array_column($pageStalled['items'], 'id'));
    $assert(!in_array($cDeal, $pageIds, true), 'scope=stalled 应排除已成交状态');

    // 系统定时任务 applyScope=false 应能查到全部超期客资
    $stalledGlobal = Customer::stalledList(15, 500, false);
    $idsGlobal = array_map('intval', array_column($stalledGlobal, 'id'));
    $assert(in_array($c1, $idsGlobal, true) && in_array($c2, $idsGlobal, true), '全局模式应包含所有员工超期客资');
});

$test('Customer::dailyTrend 成交趋势按当前用户数据范围隔离', static function () use ($assert, $admin, $sales01, $sales02): void {
    Auth::actingAs((int) $admin['id']);
    $today = today();
    $cOther = CustomerService::create(['name' => '他人成交客', 'phone' => '13800110010', 'assigned_to' => (int) $sales02['id'], 'status' => 'following']);
    FollowUp::insert([
        'customer_id' => $cOther, 'user_id' => (int) $sales02['id'],
        'follow_at' => $today . ' 12:00:00', 'follow_type' => '电话',
        'status_after' => 'deal', 'content' => '测试成交', 'created_at' => now(),
    ]);

    Auth::actingAs((int) $sales01['id']);
    $trendSelf = Customer::dailyTrend([], $today, $today);
    $selfDeals = (int) ($trendSelf[0]['deal'] ?? 0);

    Auth::actingAs((int) $admin['id']);
    $trendAll = Customer::dailyTrend([], $today, $today);
    $allDeals = (int) ($trendAll[0]['deal'] ?? 0);

    $assert($allDeals > $selfDeals, '管理员应看到比销售1更多的成交数，销售1不应泄露他人成交');
});

$test('跨部门 assign/recycle 越权拦截 + addFollowUp 防 deal/pool 绕过', static function () use ($assert, $assertThrows, $admin, $manager01, $sales01, $sales02): void {
    Auth::actingAs((int) $admin['id']);
    // 给销售2（假设与 manager01 不同部门；若同部门则找一个不同部门的员工）
    $otherDeptUser = Database::one(
        'SELECT * FROM users WHERE department_id IS NOT NULL AND department_id <> ? AND status = 1 LIMIT 1',
        [(int) $manager01['department_id']]
    );
    $assert($otherDeptUser !== null, '演示数据中应存在不同部门的员工');
    $cOtherDept = CustomerService::create([
        'name' => '外部门客资', 'phone' => '13800110020', 'assigned_to' => (int) $otherDeptUser['id'], 'status' => 'following',
    ]);

    // manager01 不能分配或回收外部门客资
    Auth::actingAs((int) $manager01['id']);
    $assertThrows(
        static fn() => CustomerService::assign($cOtherDept, (int) $sales01['id']),
        '数据权限范围',
        '跨部门 assign 应被拦截'
    );
    $assertThrows(
        static fn() => CustomerService::recycle($cOtherDept),
        '数据权限范围',
        '跨部门 recycle 应被拦截'
    );

    // 无 customer.assign 与 report.view 权限的初级销售不能通过跟进记录绕过成交审批
    Auth::actingAs((int) $admin['id']);
    $juniorRoleId = \App\Models\Role::insert([
        'name'        => '初级顾问',
        'code'        => 'junior_test',
        'permissions' => json_encode(['customer.view', 'followup.view', 'followup.create']),
        'is_system'   => 0,
    ]);
    $juniorUid = User::insert([
        'username'      => 'junior_test',
        'password'      => password_hash('123456', PASSWORD_DEFAULT),
        'real_name'     => '初级测试',
        'role_id'       => $juniorRoleId,
        'department_id' => (int) $sales01['department_id'],
        'status'        => 1,
    ]);
    $cJunior = CustomerService::create([
        'name' => '初级顾问跟进测试客', 'phone' => '13800110022', 'assigned_to' => $juniorUid, 'status' => 'following',
    ]);
    Auth::actingAs($juniorUid);
    $assertThrows(
        static fn() => CustomerService::addFollowUp($cJunior, ['content' => '尝试直接成交', 'status_after' => 'deal']),
        '标记成交',
        '无成交权限角色通过跟进设 deal 应被拦截'
    );

    // 销售1 无 customer.recycle 权限，不能通过跟进记录把客资丢回公海
    Auth::actingAs((int) $admin['id']);
    $cMine = CustomerService::create([
        'name' => '销售1跟进测试客', 'phone' => '13800110021', 'assigned_to' => (int) $sales01['id'], 'status' => 'following',
    ]);
    Auth::actingAs((int) $sales01['id']);
    $assertThrows(
        static fn() => CustomerService::addFollowUp($cMine, ['content' => '尝试直接回公海', 'status_after' => 'pool']),
        '回收客资',
        '普通销售通过跟进设 pool 应被拦截'
    );

    // 管理员通过跟进将状态置为 pool 时，必须同步清空归属人、部门与成交额
    Auth::actingAs((int) $admin['id']);
    CustomerService::addFollowUp($cMine, ['content' => '无效释放回公海', 'status_after' => 'pool']);
    $after = Customer::find($cMine);
    $assert($after['status'] === 'pool' && $after['assigned_to'] === null && $after['department_id'] === null, '跟进置为 pool 后应清空归属');
});

echo "\n=== 4. 导入与录音业务 ===\n";

$test('CustomerImportService 规范化 +86 / 86 号码并拦截重复', static function () use ($assert, $admin, $tmpDir): void {
    Auth::actingAs((int) $admin['id']);
    $csvPath = $tmpDir . '/import.csv';
    file_put_contents($csvPath, "\xEF\xBB\xBF客户姓名,联系电话,优先级\n甲客户,+8613900990001,高\n乙客户,8613900990001,中\n丙客户,13900990001,低\n");
    $parsed = CustomerImportService::parse($csvPath);
    $assert(empty($parsed['missing']), 'CSV 表头映射不应缺失');

    $report = CustomerImportService::run($parsed['rows'], $parsed['map'], ['owner_mode' => 'pool']);
    $assert($report['imported'] === 1 && $report['skipped'] === 2 && $report['failed'] === 0,
        '同号码的 +86/86/11位应仅导入 1 条并跳过 2 条，实际：' . json_encode($report, JSON_UNESCAPED_UNICODE));

    $saved = Customer::findByPhone('13900990001');
    $assert($saved !== null && $saved['name'] === '甲客户', '+86 号码应规范化为 11 位落库');
});

$test('RecordingService 拦截跨权限绑定客资并支持 Mock AI 分析自动生成跟进', static function () use ($assert, $assertThrows, $admin, $sales01, $sales02, $tmpDir): void {
    Auth::actingAs((int) $admin['id']);
    $c1 = CustomerService::create(['name' => '录音归属客1', 'phone' => '13800110031', 'assigned_to' => (int) $sales01['id'], 'status' => 'following']);
    $c2 = CustomerService::create(['name' => '录音归属客2', 'phone' => '13800110032', 'assigned_to' => (int) $sales02['id'], 'status' => 'following']);

    $audioTmp1 = $tmpDir . '/sample1.mp3';
    file_put_contents($audioTmp1, '0123456789ABCDEF');

    Auth::actingAs((int) $sales01['id']);
    $assertThrows(
        static fn() => RecordingService::upload([
            'name' => 'call.mp3', 'tmp_name' => $audioTmp1, 'size' => 16, 'error' => UPLOAD_ERR_OK, 'type' => 'audio/mpeg',
        ], ['customer_id' => $c2, 'phone' => '13800110032']),
        '数据权限范围',
        '销售1不应将录音挂载到销售2的客资'
    );

    $audioTmp2 = $tmpDir . '/sample2.mp3';
    file_put_contents($audioTmp2, '0123456789ABCDEF');
    $rec = RecordingService::upload([
        'name' => 'call.mp3', 'tmp_name' => $audioTmp2, 'size' => 16, 'error' => UPLOAD_ERR_OK, 'type' => 'text/html',
    ], [
        'customer_id' => $c1,
        'phone'       => '13800110031',
        'transcript'  => '客户对年度套餐很感兴趣，希望下周发报价单确认预算。',
    ]);
    $assert($rec['status'] === 'completed', 'Mock LLM 分析后状态应为 completed');
    $assert(!empty($rec['followup_id']), '应自动生成跟进记录');
});

$test('标签规范化、去重与按标签筛选', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    $assert(Customer::normalizeTags(' 高意向，老客户,高意向 ;%x_ ') === ',高意向,老客户,x,', '标签应去重并清除通配符：' . var_export(Customer::normalizeTags(' 高意向，老客户,高意向 ;%x_ '), true));
    $assert(Customer::normalizeTags('') === null, '空标签应为 null');
    $now = now();
    $id = Customer::insert(['name' => '标签客', 'phone' => '13700000001', 'status' => 'new', 'priority' => 'medium',
        'tags' => Customer::normalizeTags('VIP,试用'), 'follow_count' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $hit = Customer::paginate(['tag' => 'VIP'], 1, 50);
    $ids = array_map(static fn($r) => (int) $r['id'], $hit['items']);
    $assert(in_array($id, $ids, true), '按标签 VIP 应命中');
    $miss = Customer::paginate(['tag' => 'VI'], 1, 50);
    $assert(!in_array($id, array_map(static fn($r) => (int) $r['id'], $miss['items']), true), '标签应精确匹配而非前缀');
});

$test('重复客户检测与合并', static function () use ($assert, $admin, $assertThrows): void {
    Auth::actingAs((int) $admin['id']);
    $now = now();
    $mk = static fn(string $n, string $tags, int $fc) => Customer::insert(['name' => $n, 'phone' => '13700000002', 'status' => 'new',
        'priority' => 'medium', 'tags' => $tags, 'follow_count' => $fc, 'last_follow_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    $a = $mk('主客户', ',A,', 1);
    $b = $mk('重复客户', ',B,', 2);
    Database::insert('followups', ['customer_id' => $b, 'user_id' => (int) $admin['id'], 'follow_at' => $now, 'content' => 'x', 'created_at' => $now]);

    $found = false;
    foreach (Customer::duplicateGroups() as $g) {
        if ($g['key'] === '13700000002' && count($g['items']) === 2) { $found = true; }
    }
    $assert($found, '应检测到同手机号重复组');

    $assertThrows(static fn() => CustomerService::merge($a, $a), '自身', '不能合并到自身');
    CustomerService::merge($a, $b);
    $assert(Customer::find($b) === null, '被合并客户应删除');
    $p = Customer::find($a);
    $assert((int) $p['follow_count'] === 3, '跟进次数应累加');
    $assert($p['tags'] === ',A,B,', '标签应合并，实际 ' . $p['tags']);
    $assert((int) Database::value('SELECT COUNT(*) FROM followups WHERE customer_id = ?', [$a], 0) === 1, '跟进记录应迁移到保留客户');
});

echo "\n=== 5. HTTP 端到端冒烟测试 ===\n";

// 启动独立临时 PHP 内置服务器测试真实 HTTP 路由、鉴权、Range 响应
$port = 18765 + (getmypid() % 1000);
$routerScript = $tmpDir . '/test_router.php';
$routerCode = <<<PHP
<?php
\$_SERVER['SCRIPT_NAME'] = '/index.php';
define('BASE_PATH', '{$basePath}');
\$GLOBALS['__TEST_DB'] = '{$tmpDb}';
\$GLOBALS['__TEST_REC'] = '{$tmpRecDir}';
require BASE_PATH . '/src/bootstrap.php';
\$GLOBALS['config']['database']['driver'] = 'sqlite';
\$GLOBALS['config']['database']['sqlite']['path'] = \$GLOBALS['__TEST_DB'];
\$GLOBALS['config']['recordings']['storage_dir'] = \$GLOBALS['__TEST_REC'];
\$GLOBALS['config']['recordings']['ai']['llm']['driver'] = 'mock';
\\App\\Support\\Database::reset();
\\App\\Support\\Setting::applyToConfig();

session_name((string) config('security.session_name', 'crm_session'));
session_start();

\$router = new \\App\\Support\\Router();
require BASE_PATH . '/routes/web.php';
\$router->dispatch();
PHP;
file_put_contents($routerScript, $routerCode);

$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $basePath . '/public', $routerScript],
    $descriptors,
    $pipes,
    $basePath
);
$assert(is_resource($proc), '无法启动测试 HTTP 服务器');

// 等待端口就绪
$ready = false;
for ($i = 0; $i < 30; $i++) {
    $sock = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
    if ($sock) {
        fclose($sock);
        $ready = true;
        break;
    }
    usleep(100000);
}

$http = static function (string $method, string $path, array $headers = [], ?string $body = null) use ($port): array {
    $hdrLines = [];
    foreach ($headers as $k => $v) {
        $hdrLines[] = "{$k}: {$v}";
    }
    $ctx = stream_context_create([
        'http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $hdrLines),
            'content'       => $body ?? '',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout'       => 5,
        ],
    ]);
    $respBody = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
    $respHeaders = $http_response_header ?? [];
    $status = 0;
    if (isset($respHeaders[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $respHeaders[0], $m)) {
        $status = (int) $m[1];
    }
    $headerMap = [];
    foreach (array_slice($respHeaders, 1) as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $headerMap[strtolower(trim($k))][] = trim($v);
        }
    }
    return ['status' => $status, 'headers' => $headerMap, 'body' => $respBody];
};

try {
    $assert($ready, '测试 HTTP 服务器未能在超时内启动');

    $test('API 登录 + 拒绝销售访问公海（scope=pool 与 assigned_to=none 均返回 JSON 403）', static function () use ($assert, $http): void {
        $login = $http('POST', '/api/login', ['Content-Type' => 'application/json'], json_encode([
            'username' => 'sales01', 'password' => '123456',
        ]));
        $assert($login['status'] === 200, 'API 登录应返回 200，实际 ' . $login['status']);
        $data = json_decode($login['body'], true);
        $token = (string) ($data['token'] ?? '');
        $assert($token !== '', '应返回 API token');

        $r1 = $http('GET', '/api/customers?scope=pool', ['X-Api-Token' => $token]);
        $assert($r1['status'] === 403, 'sales01 访问 scope=pool 应返回 403');

        $r2 = $http('GET', '/api/customers?assigned_to=none', ['X-Api-Token' => $token]);
        $assert($r2['status'] === 403, 'sales01 访问 assigned_to=none 应返回 403');

        // 不带 Accept: application/json 时，无导入权限的 API 仍应返回 JSON 403（而非 HTML）
        $r3 = $http('POST', '/api/customers/import', ['X-Api-Token' => $token]);
        $assert($r3['status'] === 403, '无导入权限应返回 403');
        $j3 = json_decode($r3['body'], true);
        $assert(is_array($j3) && ($j3['ok'] ?? true) === false, 'API 403 必须返回 JSON 而不是 HTML');
    });

    $test('API 录音 Range 请求返回精确字节数、安全 MIME 与 nosniff', static function () use ($assert, $http): void {
        $login = $http('POST', '/api/login', ['Content-Type' => 'application/json'], json_encode([
            'username' => 'sales01', 'password' => '123456',
        ]));
        $token = (string) (json_decode($login['body'], true)['token'] ?? '');
        $rec = Database::one('SELECT id FROM call_recordings ORDER BY id DESC LIMIT 1');
        $assert($rec !== null, '应存在测试录音');

        $r = $http('GET', '/api/recordings/' . $rec['id'] . '/audio', [
            'X-Api-Token' => $token,
            'Range'       => 'bytes=2-5',
        ]);
        $assert($r['status'] === 206, 'Range 请求应返回 206，实际 ' . $r['status']);
        $assert($r['body'] === '2345', 'Range bytes=2-5 应精确返回 4 字节 "2345"，实际 "' . $r['body'] . '"');
        $ct = $r['headers']['content-type'][0] ?? '';
        $assert($ct === 'audio/mpeg', '应使用扩展名白名单 MIME (audio/mpeg) 而非上传伪造的 text/html，实际 ' . $ct);
        $assert(($r['headers']['x-content-type-options'][0] ?? '') === 'nosniff', '应携带 X-Content-Type-Options: nosniff');
    });

    $test('API requireToken 节流更新 last_used_at（60 秒内不重复写库）', static function () use ($assert, $http): void {
        $login = $http('POST', '/api/login', ['Content-Type' => 'application/json'], json_encode([
            'username' => 'admin', 'password' => 'admin123',
        ]));
        $token = (string) (json_decode($login['body'], true)['token'] ?? '');
        $before = Database::value('SELECT last_used_at FROM user_tokens WHERE token = ?', [$token]);
        $r = $http('GET', '/api/profile', ['X-Api-Token' => $token]);
        $assert($r['status'] === 200, 'GET /api/profile 应返回 200');
        $after = Database::value('SELECT last_used_at FROM user_tokens WHERE token = ?', [$token]);
        $assert($before === $after, '1 分钟内重复请求不应频繁写库更新 last_used_at');
    });

    $test('Web 404 页面对路径做 HTML 转义（防 XSS）', static function () use ($assert, $http): void {
        $r = $http('GET', '/notfound-%3Cscript%3Ealert(1)%3C/script%3E');
        $assert($r['status'] === 404, '不存在路由应返回 404');
        $assert(!str_contains($r['body'], '<script>alert(1)</script>'), '404 页面不应输出未转义的 script 标签');
    });
} finally {
    foreach ($pipes as $p) {
        if (is_resource($p)) {
            fclose($p);
        }
    }
    proc_terminate($proc);
    proc_close($proc);
}

echo "\n结果：{$passed} 通过，{$failed} 失败\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}
exit(0);
