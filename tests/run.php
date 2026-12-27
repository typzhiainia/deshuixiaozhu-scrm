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

$test('Customer::dailyTrend 成交趋势与新增趋势共用渠道等筛选口径', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    $today = today();
    $c = CustomerService::create([
        'name' => '渠道口径客', 'phone' => '13800110011', 'assigned_to' => (int) $admin['id'],
        'status' => 'following', 'source' => '测试渠道A',
    ]);
    FollowUp::insert([
        'customer_id' => $c, 'user_id' => (int) $admin['id'],
        'follow_at' => $today . ' 13:00:00', 'follow_type' => '电话',
        'status_after' => 'deal', 'content' => '测试渠道成交', 'created_at' => now(),
    ]);

    $hit = Customer::dailyTrend(['source' => '测试渠道A'], $today, $today);
    $miss = Customer::dailyTrend(['source' => '测试渠道B'], $today, $today);
    $assert((int) ($hit[0]['deal'] ?? 0) >= 1, '匹配渠道应统计到成交趋势');
    $assert((int) ($miss[0]['deal'] ?? 0) === 0, '不匹配渠道不应统计到成交趋势');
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

$test('RecordingService 按手机号上传时不得关联数据范围外的客资', static function () use ($assert, $admin, $sales01, $sales02, $tmpDir): void {
    Auth::actingAs((int) $admin['id']);
    $cOther = CustomerService::create(['name' => '他人手机号客资', 'phone' => '13800110033', 'assigned_to' => (int) $sales02['id'], 'status' => 'following']);
    $cOwn = CustomerService::create(['name' => '本人手机号客资', 'phone' => '13800110034', 'assigned_to' => (int) $sales01['id'], 'status' => 'following']);
    $followBefore = (int) Database::value('SELECT COUNT(*) FROM followups WHERE customer_id = ?', [$cOther], 0);

    Auth::actingAs((int) $sales01['id']);
    $tmpOther = $tmpDir . '/scope_other.mp3';
    file_put_contents($tmpOther, '0123456789ABCDEF');
    $recOther = RecordingService::upload([
        'name' => 'call.mp3', 'tmp_name' => $tmpOther, 'size' => 16, 'error' => UPLOAD_ERR_OK, 'type' => 'audio/mpeg',
    ], ['phone' => '13800110033']);
    $assert(empty($recOther['customer_id']), '不应自动关联数据范围外客户的手机号');

    $tmpOwn = $tmpDir . '/scope_own.mp3';
    file_put_contents($tmpOwn, '0123456789ABCDEF');
    $recOwn = RecordingService::upload([
        'name' => 'call.mp3', 'tmp_name' => $tmpOwn, 'size' => 16, 'error' => UPLOAD_ERR_OK, 'type' => 'audio/mpeg',
    ], ['phone' => '13800110034']);
    $assert((int) $recOwn['customer_id'] === $cOwn, '数据范围内的手机号应自动关联客资');

    // +86 前缀应规范为 11 位后匹配到已有客资，而不是重复建档
    $tmpPlus = $tmpDir . '/scope_plus86.mp3';
    file_put_contents($tmpPlus, '0123456789ABCDEF');
    $recPlus = RecordingService::upload([
        'name' => 'call.mp3', 'tmp_name' => $tmpPlus, 'size' => 16, 'error' => UPLOAD_ERR_OK, 'type' => 'audio/mpeg',
    ], ['phone' => '+86 138-0011-0034']);
    $assert((int) $recPlus['customer_id'] === $cOwn, '+86 手机号应规范化并关联到已有客资');

    // 非手机号格式不应自动新建客户
    $tmpBad = $tmpDir . '/scope_badphone.mp3';
    file_put_contents($tmpBad, '0123456789ABCDEF');
    $recBad = RecordingService::upload([
        'name' => 'call.mp3', 'tmp_name' => $tmpBad, 'size' => 16, 'error' => UPLOAD_ERR_OK, 'type' => 'audio/mpeg',
    ], ['phone' => 'abc12345']);
    $assert(empty($recBad['customer_id']), '非法号码不应自动关联或建档');
    $assert((int) Database::value('SELECT COUNT(*) FROM customers WHERE phone = ?', ['abc12345'], 0) === 0, '非法号码不应自动创建客户');

    $followAfter = (int) Database::value('SELECT COUNT(*) FROM followups WHERE customer_id = ?', [$cOther], 0);
    $assert($followAfter === $followBefore, '不应向他人的客资写入跟进');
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

    $test('角色管理禁止非超管授予超出自身权限的权限（防越权提权）', static function () use ($assert, $http, $admin): void {
        Auth::actingAs((int) $admin['id']);
        $roleId = \App\Models\Role::insert([
            'name'        => '角色管理员',
            'code'        => 'role_mgr_test',
            'permissions' => json_encode(['role.manage']),
            'is_system'   => 0,
        ]);
        User::insert([
            'username'      => 'role_mgr_test',
            'password'      => password_hash('123456', PASSWORD_DEFAULT),
            'real_name'     => '角色管理员',
            'role_id'       => $roleId,
            'department_id' => null,
            'status'        => 1,
        ]);

        $loginPage = $http('GET', '/login');
        $csrf = '';
        if (preg_match('/name="_token" value="([^"]+)"/', $loginPage['body'], $m)) {
            $csrf = $m[1];
        }
        $assert($csrf !== '', '登录页应包含 CSRF 令牌');
        $cookie = '';
        foreach ((array) ($loginPage['headers']['set-cookie'] ?? []) as $c) {
            $cookie = explode(';', $c)[0];
            break;
        }
        $login = $http('POST', '/login', [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Cookie'       => $cookie,
        ], http_build_query(['_token' => $csrf, 'username' => 'role_mgr_test', 'password' => '123456']));
        $assert(in_array($login['status'], [301, 302, 303], true), '登录应重定向，实际 ' . $login['status']);
        foreach ((array) ($login['headers']['set-cookie'] ?? []) as $c) {
            if (str_starts_with($c, 'crm_session=')) {
                $cookie = explode(';', $c)[0];
                break;
            }
        }

        $rolesPage = $http('GET', '/roles', ['Cookie' => $cookie]);
        $assert($rolesPage['status'] === 200, '角色管理员应能打开角色页，实际 ' . $rolesPage['status']);
        $pageToken = '';
        if (preg_match('/name="_token" value="([^"]+)"/', $rolesPage['body'], $m)) {
            $pageToken = $m[1];
        }
        $assert($pageToken !== '', '角色页应包含 CSRF 令牌');

        $escalate = $http('POST', '/roles/' . $roleId, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Cookie'       => $cookie,
        ], http_build_query([
            '_token'      => $pageToken,
            'name'        => '角色管理员',
            'permissions' => ['data.all', 'system.setting'],
        ]));
        $assert($escalate['status'] === 403, '越权提权应返回 403，实际 ' . $escalate['status']);
        $role = \App\Models\Role::find($roleId);
        $perms = \App\Models\Role::permissionsOf($role);
        $assert(!in_array('data.all', $perms, true) && !in_array('system.setting', $perms, true), '越权权限不应写入角色');

        $create = $http('POST', '/roles', [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Cookie'       => $cookie,
        ], http_build_query([
            '_token'      => $pageToken,
            'name'        => '越权角色',
            'code'        => 'evil_role',
            'permissions' => ['data.all'],
        ]));
        $assert(in_array($create['status'], [302, 303], true), '越权创建角色应被驳回重定向，实际 ' . $create['status']);
        $assert(Database::one('SELECT id FROM roles WHERE code = ?', ['evil_role']) === null, '越权角色不应被创建');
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

echo "\n=== 6. 在线更新与打包验证 ===\n";

use App\Support\Updater;

$test('bin/release-pack.php 生成合规 scrm.zip 且排除敏感与非 Web 目录', static function () use ($assert, $basePath, $tmpDir): void {
    $outZip = $tmpDir . '/scrm.zip';
    // 后台可上传 APK 到 public/downloads/，打包时必须排除，避免把安装包打进 Web 更新包
    $dlDir = $basePath . '/public/downloads';
    $createdDir = !is_dir($dlDir);
    if ($createdDir) {
        @mkdir($dlDir, 0755, true);
    }
    $sentinel = $dlDir . '/_test_sentinel.apk';
    file_put_contents($sentinel, 'apk');
    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($basePath . '/bin/release-pack.php') . ' --out=' . escapeshellarg($outZip) . ' 2>&1', $out, $code);
    @unlink($sentinel);
    if ($createdDir) {
        @rmdir($dlDir);
    }
    $assert($code === 0, '打包脚本应返回 0：' . implode("\n", $out));
    $assert(is_file($outZip), '应生成 scrm.zip');

    $validated = Updater::validateZip($outZip, Updater::currentVersion());
    $names = array_column($validated['entries'], 'name');
    $assert(in_array('version.json', $names, true), '更新包应包含 version.json');
    $assert(in_array('src/bootstrap.php', $names, true), '更新包应包含 src/bootstrap.php');
    $assert(in_array('public/index.php', $names, true), '更新包应包含 public/index.php');
    foreach ($names as $n) {
        $assert(!preg_match('~^(storage|android|miniprogram|tests|docs|\.git|\.github|\.cnb)(/|$)~i', $n), "不应打包 {$n}");
        $assert(!str_starts_with($n, 'public/downloads/'), "不应打包后台上传目录 public/downloads：{$n}");
        $assert($n !== 'config/config.local.php', '不应打包 config/config.local.php');
    }
});

$test('Updater::validateZip 拦截穿越、.env、.git、软链接、非 SCRM 包与版本不匹配', static function () use ($assert, $assertThrows, $tmpDir): void {
    $makeZip = static function (string $path, array $files, array $symlinks = []): string {
        $z = new \ZipArchive();
        $z->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $z->addFromString($name, $content);
        }
        foreach ($symlinks as $name => $target) {
            $z->addFromString($name, $target);
            $z->setExternalAttributesName($name, \ZipArchive::OPSYS_UNIX, (0120777 << 16));
        }
        $z->close();
        return $path;
    };

    $base = ['version.json' => '{"version":"1.0.1"}', 'src/bootstrap.php' => '<?php', 'public/index.php' => '<?php'];
    $assertThrows(static fn() => Updater::validateZip($makeZip($tmpDir . '/bad_env.zip', $base + ['.env' => 'X=1'])), '不安全路径', '.env 应被拦截');
    $assertThrows(static fn() => Updater::validateZip($makeZip($tmpDir . '/bad_git.zip', $base + ['.git/config' => 'x'])), '不安全路径', '.git 应被拦截');
    $assertThrows(static fn() => Updater::validateZip($makeZip($tmpDir . '/bad_dot.zip', $base + ['../evil.php' => 'x'])), '不安全路径', '../ 应被拦截');
    $assertThrows(static fn() => Updater::validateZip($makeZip($tmpDir . '/bad_sym.zip', $base, ['link' => '/etc/passwd'])), '非法条目', '软链接应被拦截');
    $assertThrows(static fn() => Updater::validateZip($makeZip($tmpDir . '/bad_erp.zip', ['version.json' => '{"version":"1.0.1"}', 'artisan' => 'x'])), '不是有效的 SCRM 包', '非 SCRM 包应被拦截');
    $assertThrows(static fn() => Updater::validateZip($makeZip($tmpDir . '/bad_ver.zip', $base), '1.0.2'), '不一致', '版本不匹配应被拦截');
});

$test('Updater::apply 保护现场配置与 storage/ 并更新代码与 version.json', static function () use ($assert, $tmpDir): void {
    $target = $tmpDir . '/target_app';
    mkdir($target . '/config', 0755, true);
    mkdir($target . '/storage', 0755, true);
    mkdir($target . '/src', 0755, true);
    mkdir($target . '/public', 0755, true);

    file_put_contents($target . '/version.json', '{"version":"1.0.0"}');
    file_put_contents($target . '/config/config.php', "<?php return ['custom' => 'keep'];\n");
    file_put_contents($target . '/config/config.local.php', "<?php return ['secret' => 'keep-local'];\n");
    file_put_contents($target . '/storage/crm.sqlite', 'sqlite-data');
    file_put_contents($target . '/src/bootstrap.php', '<?php // old');
    file_put_contents($target . '/public/index.php', '<?php // old');

    $pkg = $tmpDir . '/upd_101.zip';
    $z = new \ZipArchive();
    $z->open($pkg, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $z->addFromString('version.json', '{"version":"1.0.1"}');
    $z->addFromString('config/config.php', "<?php return ['custom' => 'overwritten'];\n");
    $z->addFromString('config/config.local.php', "<?php return ['secret' => 'bad'];\n");
    $z->addFromString('storage/crm.sqlite', 'wiped');
    $z->addFromString('src/bootstrap.php', '<?php // new-101');
    $z->addFromString('public/index.php', '<?php // new-101');
    $z->addFromString('src/new_file.php', '<?php // added');
    $z->close();

    $res = Updater::apply($pkg, '1.0.1', false, false, $target);
    $assert($res['from'] === '1.0.0' && $res['to'] === '1.0.1', '应升级版本号 1.0.0 -> 1.0.1');
    $assert(str_contains((string) file_get_contents($target . '/src/bootstrap.php'), 'new-101'), '代码文件应被更新');
    $assert(is_file($target . '/src/new_file.php'), '新增文件应写入');
    $assert(str_contains((string) file_get_contents($target . '/config/config.php'), 'keep'), '已有 config/config.php 不得被覆盖');
    $assert(str_contains((string) file_get_contents($target . '/config/config.local.php'), 'keep-local'), 'config.local.php 不得被覆盖');
    $assert(file_get_contents($target . '/storage/crm.sqlite') === 'sqlite-data', 'storage/ 不得被覆盖');
    $assert(is_file($res['rollback_zip']), '应生成代码回滚包');
});

$test('Updater::resolveDownloadUrl 兼容相对、根相对、协议相对与绝对地址', static function () use ($assert): void {
    $srv = 'https://data.centos.club';
    $assert(Updater::resolveDownloadUrl($srv, 'api/v1/releases/download?product=scrm&v=1.0.1') === 'https://data.centos.club/api/v1/releases/download?product=scrm&v=1.0.1', '相对路径解析失败');
    $assert(Updater::resolveDownloadUrl($srv, '/api/v1/releases/download?v=1.0.1') === 'https://data.centos.club/api/v1/releases/download?v=1.0.1', '根相对路径解析失败');
    $assert(Updater::resolveDownloadUrl($srv, '//cdn.centos.club/scrm.zip') === 'https://cdn.centos.club/scrm.zip', '协议相对路径解析失败');
    $assert(Updater::resolveDownloadUrl($srv, 'https://dl.example.com/scrm.zip') === 'https://dl.example.com/scrm.zip', '绝对路径解析失败');
});

$test('Updater::versionCode 统一换算，下载与更新地址强制 HTTPS 与摘要', static function () use ($assert, $assertThrows, $tmpDir): void {
    $assert(Updater::versionCode('1.0.1') === 10001, '1.0.1 应换算为 10001');
    $assert(Updater::versionCode('v2.3.4-beta') === 20304, '带 v 与预发布后缀也应正确换算');
    $assert(Updater::versionCode('abc') === 0, '非法版本应返回 0');
    $assert(Updater::resolveDownloadUrl('http://127.0.0.1:8000', '/x.zip') === 'http://127.0.0.1:8000/x.zip', '本机调试应允许 HTTP');
    $assertThrows(static fn() => Updater::resolveDownloadUrl('https://data.centos.club', 'http://evil.example/scrm.zip'), 'HTTPS', '公网下载地址应强制 HTTPS');
    $assertThrows(static fn() => Updater::download('https://example.com/scrm.zip', $tmpDir . '/nodigest.zip', ''), 'SHA-256', '缺少摘要应拒绝下载');
});

$test('Updater 对接模拟更新中心：no_release、版本检查、SHA-256 校验与上报格式', static function () use ($assert, $assertThrows, $tmpDir): void {
    $mockDir = $tmpDir . '/mock_uc';
    mkdir($mockDir, 0755, true);
    $pkg = $mockDir . '/scrm-9.9.9.zip';
    $z = new \ZipArchive();
    $z->open($pkg, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $z->addFromString('version.json', '{"version":"9.9.9"}');
    $z->addFromString('src/bootstrap.php', '<?php');
    $z->addFromString('public/index.php', '<?php');
    $z->close();
    $digest = (string) hash_file('sha256', $pkg);
    $bytes = (int) filesize($pkg);

    $router = $mockDir . '/router.php';
    file_put_contents($router, <<<PHP
<?php
\$path = parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (\$path === '/api/v1/releases/latest') {
    if ((\$_GET['product'] ?? '') === 'empty-test') {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'no_release']);
        exit;
    }
    header('Content-Type: application/json');
    echo json_encode([
        'version' => '9.9.9',
        'notes' => 'mock release',
        'digest' => 'sha256:{$digest}',
        'bytes' => {$bytes},
        'published_at' => '2026-12-25T09:00:00+00:00',
        'download' => 'api/v1/releases/download?product=scrm&v=9.9.9',
    ]);
    exit;
}
if (\$path === '/api/v1/releases/download') {
    header('Content-Type: application/zip');
    readfile('{$pkg}');
    exit;
}
if (\$path === '/report.php') {
    file_put_contents('{$mockDir}/report.json', file_get_contents('php://input'));
    http_response_code(204);
    exit;
}
http_response_code(404);
PHP);

    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $addr = (string) stream_socket_get_name($sock, false);
    fclose($sock);
    $mockPort = (int) substr(strrchr($addr, ':'), 1);

    $mockProc = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$mockPort}", $router], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']], $mPipes);
    $prevServer = $GLOBALS['config']['updates']['server'] ?? '';
    $prevProduct = $GLOBALS['config']['updates']['product'] ?? '';
    try {
        $mockReady = false;
        for ($i = 0; $i < 40; $i++) {
            $fp = @fsockopen('127.0.0.1', $mockPort, $e1, $e2, 0.1);
            if ($fp) {
                fclose($fp);
                $mockReady = true;
                break;
            }
            usleep(100000);
        }
        $assert($mockReady, '模拟更新中心未启动');

        $GLOBALS['config']['updates']['server'] = "http://127.0.0.1:{$mockPort}";
        $GLOBALS['config']['updates']['product'] = 'empty-test';
        $empty = Updater::check();
        $assert($empty['no_release'] === true && $empty['has_update'] === false, 'no_release 应正常返回无更新');

        $GLOBALS['config']['updates']['product'] = 'scrm';
        $info = Updater::check();
        $assert($info['has_update'] === true && $info['latest'] === '9.9.9', '应检测到新版本 9.9.9');

        $dlPath = $tmpDir . '/dl.zip';
        $actualDigest = Updater::download($info['download_url'], $dlPath, $info['digest']);
        $assert($actualDigest === $digest && is_file($dlPath), '下载并校验 SHA-256 应成功');

        $assertThrows(static fn() => Updater::download($info['download_url'], $tmpDir . '/dl_bad.zip', str_repeat('0', 64)), 'SHA-256', '错误摘要应中止下载');
        $assert(!is_file($tmpDir . '/dl_bad.zip'), '摘要不匹配时不应保留文件');

        $reported = Updater::reportTelemetry('9.9.9', "http://127.0.0.1:{$mockPort}");
        $assert($reported === true, '上报接口返回 204 应判定成功');
        $rep = json_decode((string) file_get_contents($mockDir . '/report.json'), true);
        $assert(($rep['product'] ?? '') === 'scrm' && ($rep['version'] ?? '') === '9.9.9' && preg_match('/^[a-f0-9]{64}$/D', (string) ($rep['id'] ?? '')) === 1, '上报 JSON 字段不符合更新中心规范');
    } finally {
        $GLOBALS['config']['updates']['server'] = $prevServer;
        $GLOBALS['config']['updates']['product'] = $prevProduct;
        foreach ($mPipes as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
        proc_terminate($mockProc);
        proc_close($mockProc);
    }
});

$test('合并客户时保留成交金额', static function () use ($assert, $admin): void {
    $a = CustomerService::create(['name' => '合并主', 'phone' => '13800120001', 'assigned_to' => (int) $admin['id'], 'status' => 'following']);
    $b = CustomerService::create(['name' => '合并从', 'phone' => '13800120002', 'assigned_to' => (int) $admin['id'], 'status' => 'deal', 'deal_amount' => 1234]);
    CustomerService::merge($a, $b);
    $m = Customer::find($a);
    $assert((float) $m['deal_amount'] === 1234.0, '成交金额应并入主客户');
    $assert($m['status'] === 'deal', '状态应随成交金额升为成交');
});

$test('回收客资清空成交金额、补录旧跟进不倒退最近跟进时间', static function () use ($assert, $admin, $tmpDir): void {
    Auth::actingAs((int) $admin['id']);

    // 回收已成交客资应清空金额
    $deal = CustomerService::create([
        'name' => '回收成交客', 'phone' => '13800110051', 'assigned_to' => (int) $admin['id'],
        'status' => 'deal', 'deal_amount' => 1234,
    ]);
    CustomerService::recycle($deal, '测试回收');
    $afterRecycle = Customer::find($deal);
    $assert($afterRecycle['status'] === 'pool' && $afterRecycle['assigned_to'] === null, '回收后应回到公海池');
    $assert($afterRecycle['deal_amount'] === null, '回收后应清空成交金额');

    // 补录历史跟进不能把 last_follow_at 往回改
    $c = CustomerService::create([
        'name' => '跟进时间客', 'phone' => '13800110052', 'assigned_to' => (int) $admin['id'], 'status' => 'following',
    ]);
    Database::run('UPDATE customers SET last_follow_at = ? WHERE id = ?', ['2026-12-20 10:00:00', $c]);
    CustomerService::addFollowUp($c, [
        'content' => '补录 2025 年历史跟进', 'follow_at' => '2025-01-01 09:00:00', 'follow_type' => '电话',
    ]);
    $latest = Database::value('SELECT last_follow_at FROM customers WHERE id = ?', [$c]);
    $assert($latest === '2026-12-20 10:00:00', '补录旧跟进不应让最近跟进时间倒退，实际 ' . $latest);
    CustomerService::addFollowUp($c, [
        'content' => '更新的跟进', 'follow_at' => '2026-12-21 09:00:00', 'follow_type' => '电话',
    ]);
    $latest2 = Database::value('SELECT last_follow_at FROM customers WHERE id = ?', [$c]);
    $assert($latest2 === '2026-12-21 09:00:00', '较新的跟进应推进最近跟进时间');

    // 旧录音自动生成跟进同样不能倒退 last_follow_at
    $cRec = CustomerService::create([
        'name' => '旧录音客', 'phone' => '13800110053', 'assigned_to' => (int) $admin['id'], 'status' => 'following',
    ]);
    Database::run('UPDATE customers SET last_follow_at = ? WHERE id = ?', ['2026-12-22 10:00:00', $cRec]);
    $audio = $tmpDir . '/old_call.mp3';
    file_put_contents($audio, '0123456789ABCDEF');
    RecordingService::upload([
        'name' => 'call.mp3', 'tmp_name' => $audio, 'size' => 16, 'error' => UPLOAD_ERR_OK, 'type' => 'audio/mpeg',
    ], [
        'customer_id' => $cRec, 'phone' => '13800110053',
        'call_time'   => '2025-02-02 10:00:00',
        'transcript'  => '客户对年度套餐很感兴趣，希望下周发报价单确认预算。',
    ]);
    $latestRec = Database::value('SELECT last_follow_at FROM customers WHERE id = ?', [$cRec]);
    $assert($latestRec === '2026-12-22 10:00:00', '旧录音生成跟进不应让最近跟进时间倒退，实际 ' . $latestRec);
});

$test('合并重复客户时保留从客户的差异手机号', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    $a = CustomerService::create(['name' => '微信重复主', 'phone' => '13800110061', 'wechat' => 'same_wx_merge', 'assigned_to' => (int) $admin['id'], 'status' => 'following']);
    $b = CustomerService::create(['name' => '微信重复从', 'phone' => '13800110062', 'wechat' => 'same_wx_merge', 'assigned_to' => (int) $admin['id'], 'status' => 'following', 'remark' => '从客户备注']);
    CustomerService::merge($a, $b);
    $p = Customer::find($a);
    $assert(Customer::find($b) === null, '被合并客户应删除');
    $assert(str_contains((string) $p['remark'], '13800110062'), '从客户的差异手机号应保留在备注中');
    $assert(str_contains((string) $p['remark'], '从客户备注'), '从客户备注应保留');
});

$test('清除演示数据：退回演示账号名下正式客资并删除演示账号/客资', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    $assert(Installer::hasDemoData() === true, '演示数据存在时 hasDemoData 应为 true');
    $sales = User::findByUsername('sales01');
    $assert($sales !== null, '演示账号 sales01 应存在');
    $real = CustomerService::create([
        'name' => '演示账号名下正式客资', 'phone' => '13800110044',
        'assigned_to' => (int) $sales['id'], 'status' => 'following',
    ]);
    $now = now();
    Database::insert('call_recordings', [
        'customer_id' => null, 'user_id' => (int) $sales['id'], 'phone' => '13800110044',
        'direction' => 'outbound', 'call_time' => $now, 'duration' => 12,
        'file_path' => 'test/demo_caller.mp3', 'file_size' => 10, 'mime_type' => 'audio/mpeg',
        'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $recId = (int) Database::value('SELECT MAX(id) FROM call_recordings', [], 0);

    $stats = Installer::clearDemoData((int) $admin['id']);
    $assert($stats['users'] >= 6, '应删除 6 个演示账号，实际 ' . $stats['users']);
    $assert($stats['pooled'] >= 1, '应退回演示账号名下的正式客资');
    $assert(User::findByUsername('sales01') === null, '演示账号应已删除');
    $assert(Installer::hasDemoData() === false, '清理后 hasDemoData 应为 false');
    $assert((int) Database::value("SELECT COUNT(*) FROM customers WHERE remark LIKE '演示数据，来源渠道：%'", [], 0) === 0, '演示客资应已清空');
    $after = Customer::find($real);
    $assert($after !== null && $after['assigned_to'] === null && $after['status'] === 'pool', '正式客资应保留并退回公海池');
    $rec = Database::one('SELECT * FROM call_recordings WHERE id = ?', [$recId]);
    $assert($rec !== null && (int) $rec['user_id'] === (int) $admin['id'], '演示账号上传的录音应转交操作人');
});

echo "\n=== 6. v1.2 / v1.3 电销核心能力与自动化 ===\n";

$test('mask_phone 手机号脱敏与 Notifier 类型识别', static function () use ($assert): void {
    $assert(mask_phone('13800138001', true) === '138****8001', '11 位手机号应脱敏为 138****8001');
    $assert(mask_phone('02112345678', true) === '123****78' || str_contains(mask_phone('02112345678', true), '****'), '固话也应包含 ****');
    $assert(\App\Support\Notifier::detectType('https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=x') === 'wecom', '应识别企业微信');
    $assert(\App\Support\Notifier::detectType('https://oapi.dingtalk.com/robot/send?access_token=x') === 'dingtalk', '应识别钉钉');
    $assert(\App\Support\Notifier::detectType('https://open.feishu.cn/open-apis/bot/v2/hook/x') === 'feishu', '应识别飞书');
});

$test('录音关键词质检与通话统计看板 CallRecording::callStats()', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    $GLOBALS['config']['business']['qc_sensitive_words'] = '退费,私单';
    $GLOBALS['config']['business']['qc_intent_words'] = '报价,合同';
    $GLOBALS['config']['business']['valid_call_seconds'] = 30;
    $now = now();
    $cid = Customer::insert([
        'name' => '质检测试客户', 'phone' => '13600001122', 'status' => 'following',
        'priority' => 'medium', 'follow_count' => 0, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $rid = Database::insert('call_recordings', [
        'user_id' => (int) $admin['id'], 'customer_id' => $cid, 'phone' => '13600001122',
        'direction' => 'outbound', 'duration' => 65, 'call_time' => $now,
        'file_path' => 'test/qc1.mp3', 'file_size' => 10, 'mime_type' => 'audio/mpeg',
        'status' => 'completed', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $qc = RecordingService::runKeywordQc('客户说希望先发报价，另外不要走私单。', ['id' => $rid, 'customer_id' => $cid, 'phone' => '13600001122']);
    $assert(in_array('私单', $qc['sensitive_hits'], true), '应命中敏感词 私单');
    $assert(in_array('报价', $qc['intent_tags'], true), '应命中意向词 报价');
    $after = Customer::find($cid);
    $assert(in_array('报价', Customer::tagList($after['tags'] ?? ''), true), '意向词应自动追加为客户标签');

    Database::update('call_recordings', ['analysis' => json_encode(['qc' => $qc], JSON_UNESCAPED_UNICODE)], 'id = ?', [$rid]);
    Database::insert('call_recordings', [
        'user_id' => (int) $admin['id'], 'customer_id' => $cid, 'phone' => '13600001122',
        'direction' => 'inbound', 'duration' => 12, 'call_time' => $now,
        'file_path' => 'test/qc2.mp3', 'file_size' => 10, 'mime_type' => 'audio/mpeg',
        'status' => 'completed', 'created_at' => $now, 'updated_at' => $now,
    ]);
    $stats = CallRecording::callStats([], 30);
    $assert($stats['total_calls'] >= 2, '总通次应至少为 2');
    $assert($stats['valid_calls'] >= 1, '有效通话应至少为 1');
    $assert($stats['qc_alerts'] >= 1, '质检敏感词预警应至少为 1');
    $assert(!empty($stats['by_user']), '员工排行不应为空');
});

$test('autoAssign 轮询分配与 first_follow_minutes 超时未首呼回收', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    $now = now();
    $u1 = Database::insert('users', [
        'username' => 'rr_user_1', 'password' => password_hash('123456', PASSWORD_DEFAULT),
        'real_name' => '轮询甲', 'role_id' => (int) $admin['role_id'], 'status' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $u2 = Database::insert('users', [
        'username' => 'rr_user_2', 'password' => password_hash('123456', PASSWORD_DEFAULT),
        'real_name' => '轮询乙', 'role_id' => (int) $admin['role_id'], 'status' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $GLOBALS['config']['business']['auto_assign_mode'] = 'round_robin';
    $GLOBALS['config']['business']['auto_assign_users'] = $u1 . ',' . $u2;
    \App\Support\Setting::set('auto_assign_last_uid', '0');

    $c1 = Customer::insert(['name' => '轮询客户1', 'phone' => '13500001101', 'status' => 'pool', 'priority' => 'medium', 'follow_count' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $c2 = Customer::insert(['name' => '轮询客户2', 'phone' => '13500001102', 'status' => 'pool', 'priority' => 'medium', 'follow_count' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $a1 = CustomerService::autoAssign($c1);
    $a2 = CustomerService::autoAssign($c2);
    $assert($a1 === $u1 && $a2 === $u2, '轮询应依次分配给 u1/u2，实际 ' . var_export([$a1, $a2], true));

    // 模拟超时未首呼回收
    $GLOBALS['config']['business']['first_follow_minutes'] = 30;
    Database::update('customers', ['assigned_at' => date('Y-m-d H:i:s', time() - 3600), 'follow_count' => 0], 'id = ?', [$c1]);
    $recycled = CustomerService::autoRecycle();
    $assert(isset($recycled[$c1]), '新线索超时 30 分钟未首呼应被自动回收');
    $assert(Customer::find($c1)['status'] === 'pool' && Customer::find($c1)['assigned_to'] === null, '回收后应回到公海池');
});

$test('产品与合同管理：明细汇总、回款统计与 30 天内到期', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    $now = now();
    $pid = \App\Models\Product::insert([
        'name' => '电销年卡', 'code' => 'DX-01', 'category' => '套餐',
        'unit' => '套', 'price' => 1200, 'status' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $cid = Customer::insert([
        'name' => '合同测试客', 'phone' => '13400001122', 'status' => 'deal',
        'priority' => 'high', 'follow_count' => 0, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $ctId = \App\Models\Contract::insert([
        'contract_no' => \App\Models\Contract::generateNo(),
        'title' => '测试年度合同', 'customer_id' => $cid, 'owner_id' => (int) $admin['id'],
        'status' => 'active', 'total_amount' => 0, 'paid_amount' => 600,
        'sign_date' => date('Y-m-d'), 'start_date' => date('Y-m-d'),
        'end_date' => date('Y-m-d', strtotime('+10 days')),
        'created_at' => $now, 'updated_at' => $now,
    ]);
    $sum = \App\Models\Contract::replaceItems($ctId, [
        ['product_id' => $pid, 'product_name' => '电销年卡', 'unit' => '套', 'unit_price' => 1200, 'quantity' => 2],
    ]);
    \App\Models\Contract::updateById($ctId, ['total_amount' => $sum]);
    $assert($sum === 2400.0, '明细自动汇总应为 2400');

    $summary = \App\Models\Contract::summary();
    $assert($summary['total_count'] >= 1, '合同数应 >= 1');
    $assert($summary['total_amount'] >= 2400.0, '合同总额应 >= 2400');
    $assert($summary['paid_amount'] >= 600.0, '已回款应 >= 600');
    $assert($summary['expiring_30d'] >= 1, '30 天内到期合同数应 >= 1');
    $assert(count(\App\Models\Contract::listByCustomer($cid)) === 1, '按客户查询应命中 1 份合同');
});

$test('广告平台适配器：巨量 / 百度 / 腾讯 / 快手 回调解析、去重与响应格式', static function () use ($assert): void {
    $oe = \App\Services\AdPlatformService::parseWebhookPayload('oceanengine', [
        'data' => ['clue_id' => 'oe1001', 'name' => '抖音客', 'telphone' => '+8613300001101', 'city_name' => '深圳'],
    ]);
    $assert($oe['phone'] === '13300001101' && $oe['source'] === '巨量引擎', '巨量引擎解析异常');
    $r1 = \App\Services\AdPlatformService::ingestLead($oe);
    $assert($r1['duplicate'] === false && $r1['customer_id'] > 0, '巨量线索首次应入库');
    $r1dup = \App\Services\AdPlatformService::ingestLead($oe);
    $assert($r1dup['duplicate'] === true && $r1dup['customer_id'] === $r1['customer_id'], '重复手机号应去重');

    $bd = \App\Services\AdPlatformService::parseWebhookPayload('baidu', [
        'clue' => ['user_name' => '百度客', 'mobile' => '13300001102', 'form_name' => '基木鱼咨询'],
    ]);
    $assert($bd['source'] === '百度广告' && str_contains((string) $bd['remark'], '基木鱼咨询'), '百度解析异常');
    $bdResp = \App\Services\AdPlatformService::formatWebhookResponse('baidu', ['duplicate' => false]);
    $assert(($bdResp['errno'] ?? -1) === 0, '百度响应需包含 errno=0');

    $tx = \App\Services\AdPlatformService::parseWebhookPayload('tencent', [
        'data' => ['leads_info' => ['leads_name' => '腾讯客', 'leads_tel' => '13300001103']],
    ]);
    $assert($tx['source'] === '腾讯广告', '腾讯来源异常');

    $ksResp = \App\Services\AdPlatformService::formatWebhookResponse('kuaishou', ['duplicate' => false]);
    $assert(($ksResp['result'] ?? 0) === 1, '快手响应需包含 result=1');

    $dl = \App\Services\AdPlatformService::parseWebhookPayload('douyin_local', [
        'data' => ['clue_id' => 'dl2001', 'name' => '本地推客', 'telphone' => '13300001104', 'city_name' => '成都'],
    ]);
    $assert($dl['source'] === '巨量本地推' && $dl['phone'] === '13300001104', '巨量本地推解析异常');
    $dlResp = \App\Services\AdPlatformService::formatWebhookResponse('douyin_local', ['duplicate' => false]);
    $assert(($dlResp['code'] ?? -1) === 0, '巨量本地推响应需包含 code=0');

    if (function_exists('openssl_encrypt')) {
        $key = random_bytes(32);
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt('13800138000', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        $b64 = base64_encode($nonce . $cipher . $tag);
        $plain = \App\Services\AdPlatformService::decryptAesGcm($b64, base64_encode($key));
        $assert($plain === '13800138000', 'AES-256-GCM 解密应还原明文手机号');
        $assert(\App\Services\AdPlatformService::decryptAesGcm('bad', base64_encode($key)) === null, '非法密文应返回 null');
    }

    $noToken = \App\Services\AdPlatformService::pullLeads('douyin_local', '2026-01-01 00:00:00', '2026-01-02 00:00:00');
    $assert($noToken['ok'] === false, '缺少 AccessToken 时 pullLeads 应返回 ok=false');
    $badConv = \App\Services\AdPlatformService::reportConversion('baidu', []);
    $assert($badConv['ok'] === false && $badConv['status'] === 422, '缺少百度 bd_vid/token 应返回 422');
});

$test('CustomField 行业模板、校验、读写、合并与 API 返回', static function () use ($assert, $admin): void {
    Auth::actingAs((int) $admin['id']);
    App\Support\Schema::ensureCustomFieldsTables();

    $added = \App\Models\CustomField::applyPreset('b2b');
    $assert($added === 4, 'B2B 行业模板应新增 4 个字段，实际：' . $added);
    $addedAgain = \App\Models\CustomField::applyPreset('b2b');
    $assert($addedAgain === 0, '重复导入行业模板应幂等跳过');

    $reqId = \App\Models\CustomField::insert([
        'field_key'    => 'test_budget_num',
        'label'        => '预算数字',
        'field_type'   => 'number',
        'is_required'  => 1,
        'show_in_list' => 1,
        'sort_order'   => 99,
        'status'       => 1,
        'created_at'   => now(),
        'updated_at'   => now(),
    ]);

    [$normBad, $errsBad] = \App\Models\CustomField::validateAndNormalize([$reqId => 'abc']);
    $assert(isset($errsBad['cf_' . $reqId]), '数字字段传入非数字应校验失败');

    [$normEmpty, $errsEmpty] = \App\Models\CustomField::validateAndNormalize([]);
    $assert(isset($errsEmpty['cf_' . $reqId]), '必填字段留空应校验失败');

    $needsField = \App\Models\CustomField::findByKey('b2b_needs');
    $assert($needsField !== null, '应存在 b2b_needs 多选字段');
    $needsId = (int) $needsField['id'];

    [$normOk, $errsOk] = \App\Models\CustomField::validateAndNormalize([
        $reqId   => '50000',
        $needsId => ['降本增效', '线索获客', '非法选项'],
    ]);
    $assert(!$errsOk, '合法自定义字段应校验通过：' . json_encode($errsOk, JSON_UNESCAPED_UNICODE));

    $c1 = CustomerService::create(['name' => '自定义主客户', 'phone' => '13900880001', 'assigned_to' => (int) $admin['id']]);
    $c2 = CustomerService::create(['name' => '自定义从客户', 'phone' => '13900880002', 'assigned_to' => (int) $admin['id']]);

    \App\Models\CustomField::saveValues($c1, [$reqId => '50000']);
    \App\Models\CustomField::saveValues($c2, $normOk);

    $pVals = \App\Models\CustomField::valuesForCustomer($c1);
    $assert(($pVals[$reqId] ?? '') === '50000', '保存后的数值应可读取');
    $assert(!isset($pVals[$needsId]), '合并前主客户不应有 b2b_needs');

    \App\Models\CustomField::mergeValues($c1, $c2);
    $after = \App\Models\CustomField::valuesForCustomer($c1);
    $assert(\App\Models\CustomField::formatValue($needsField, $after[$needsId] ?? '') === '降本增效、线索获客', '合并后应补全多选值并过滤非法选项');
    $assert(empty(\App\Models\CustomField::valuesForCustomer($c2)), '合并后从客户自定义值应被清理');

    $api = \App\Models\CustomField::apiPayloadForCustomer($c1);
    $assert(is_array($api) && count($api) >= 5, 'API payload 应包含所有启用自定义字段');

    \App\Models\CustomField::deleteField($reqId);
    $assert(\App\Models\CustomField::find($reqId) === null, '删除字段后定义应不存在');
});

echo "\n结果：{$passed} 通过，{$failed} 失败\n";
if ($failed > 0) {
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}
exit(0);
