<?php

namespace App\Support;

/**
 * 安装器：建表 + 初始化角色 / 部门 / 管理员 + 演示数据
 */
class Installer
{
    public static function isInstalled(): bool
    {
        return Database::tableExists('users') && Database::tableExists('customers');
    }

    /**
     * 执行安装
     *
     * @param array{admin_username:string,admin_password:string,admin_name:string,demo:bool} $options
     * @return array<int,string> 安装日志
     */
    public static function install(array $options): array
    {
        $log = [];

        self::runSchema($log);
        $log[] = '✔ 数据表结构创建完成';

        $roleIds = self::seedRoles($log);
        self::seedDepartments($log);
        self::seedAdmin($options, $roleIds, $log);

        if (!empty($options['demo'])) {
            self::seedDemoData($roleIds, $log);
        }

        Database::reset();

        return $log;
    }

    /**
     * 执行建表脚本
     */
    private static function runSchema(array &$log): void
    {
        $driver = (string) config('database.driver', 'sqlite');
        $file = BASE_PATH . '/database/schema.' . ($driver === 'mysql' ? 'mysql' : 'sqlite') . '.sql';
        if (!is_file($file)) {
            throw new \RuntimeException('找不到建表脚本: ' . $file);
        }

        $sql = (string) file_get_contents($file);
        // 去掉注释行
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;

        foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            Database::pdo()->exec($statement);
        }
        $log[] = '✔ 已连接 ' . strtoupper($driver) . ' 数据库';
    }

    /**
     * 内置角色
     *
     * @return array<string,int>
     */
    private static function seedRoles(array &$log): array
    {
        $allPermissions = array_keys(Acl::allPermissions());
        // 除系统管理外全部权限
        $managerPermissions = array_values(array_filter($allPermissions, static function ($p) {
            return !in_array($p, ['user.manage', 'role.manage', 'system.setting', 'data.all'], true);
        }));
        $staffPermissions = [
            'customer.view', 'customer.create', 'customer.edit',
            'followup.view', 'followup.create',
            'recording.view', 'recording.upload',
            'report.view',
        ];

        $roles = [
            [
                'name'        => '系统管理员',
                'code'        => 'admin',
                'description' => '拥有全部权限，可管理员工、角色与全部客户数据',
                'permissions' => ['*'],
                'is_system'   => 1,
            ],
            [
                'name'        => '销售主管',
                'code'        => 'manager',
                'description' => '可查看并管理本部门客资，具备分配、回收与报表权限',
                'permissions' => $managerPermissions,
                'is_system'   => 1,
            ],
            [
                'name'        => '销售顾问',
                'code'        => 'staff',
                'description' => '仅可见本人名下客资，可录入与跟进，公海客资由主管分配',
                'permissions' => $staffPermissions,
                'is_system'   => 1,
            ],
        ];

        $ids = [];
        foreach ($roles as $role) {
            $existing = Database::one('SELECT id FROM roles WHERE code = ?', [$role['code']]);
            if ($existing) {
                $ids[$role['code']] = (int) $existing['id'];
                continue;
            }
            $ids[$role['code']] = Database::insert('roles', [
                'name'        => $role['name'],
                'code'        => $role['code'],
                'description' => $role['description'],
                'permissions' => json_encode($role['permissions'], JSON_UNESCAPED_UNICODE),
                'is_system'   => $role['is_system'],
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
        $log[] = '✔ 初始化 3 个内置角色（系统管理员 / 销售主管 / 销售顾问）';

        return $ids;
    }

    private static function seedDepartments(array &$log): void
    {
        foreach (['销售一部', '销售二部', '电销中心'] as $name) {
            $exists = Database::one('SELECT id FROM departments WHERE name = ?', [$name]);
            if (!$exists) {
                Database::insert('departments', ['name' => $name, 'code' => null, 'created_at' => now()]);
            }
        }
        $log[] = '✔ 初始化部门';
    }

    private static function seedAdmin(array $options, array $roleIds, array &$log): void
    {
        $username = $options['admin_username'] ?: 'admin';
        $exists = Database::one('SELECT id FROM users WHERE username = ?', [$username]);
        if (!$exists) {
            Database::insert('users', [
                'username'      => $username,
                'password'      => password_hash($options['admin_password'], PASSWORD_DEFAULT),
                'real_name'     => $options['admin_name'] ?: '系统管理员',
                'role_id'       => $roleIds['admin'] ?? 1,
                'department_id' => null,
                'status'        => 1,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
            $log[] = '✔ 创建管理员账号：' . $username;
        }
    }

    /**
     * 演示数据：部门主管、销售顾问、示例客资与跟进记录
     */
    private static function seedDemoData(array $roleIds, array &$log): void
    {
        $departments = [];
        foreach (Database::all('SELECT id, name FROM departments') as $row) {
            $departments[$row['name']] = (int) $row['id'];
        }

        $staff = [
            ['manager01', '王建国', 'manager', '销售一部', '13800000001'],
            ['manager02', '赵敏',   'manager', '销售二部', '13800000002'],
            ['sales01',   '李明',   'staff',   '销售一部', '13800000003'],
            ['sales02',   '张华',   'staff',   '销售一部', '13800000004'],
            ['sales03',   '刘洋',   'staff',   '销售二部', '13800000005'],
            ['sales04',   '陈静',   'staff',   '销售二部', '13800000006'],
        ];

        $userIds = [];
        foreach ($staff as [$username, $realName, $roleCode, $deptName, $phone]) {
            $exists = Database::one('SELECT id FROM users WHERE username = ?', [$username]);
            if ($exists) {
                $userIds[$username] = (int) $exists['id'];
                continue;
            }
            $userIds[$username] = Database::insert('users', [
                'username'      => $username,
                'password'      => password_hash('123456', PASSWORD_DEFAULT),
                'real_name'     => $realName,
                'phone'         => $phone,
                'role_id'       => $roleIds[$roleCode] ?? 1,
                'department_id' => $departments[$deptName] ?? null,
                'status'        => 1,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }
        $log[] = '✔ 创建 6 个演示员工账号（初始密码 123456）';

        $salesIds = [];
        foreach (['sales01', 'sales02', 'sales03', 'sales04'] as $key) {
            $salesIds[] = $userIds[$key];
        }

        $surnames = ['张', '王', '李', '赵', '刘', '陈', '杨', '黄', '周', '吴', '徐', '孙', '马', '朱', '胡', '郭', '何', '高', '林', '罗'];
        $givens   = ['伟', '芳', '娜', '敏', '静', '强', '磊', '洋', '艳', '杰', '娟', '涛', '明', '超', '秀英', '霞', '平', '刚', '桂英', '鹏'];
        $companies = ['星辰科技', '云图网络', '恒泰实业', '嘉合贸易', '铭远智能', '速通物流', '鼎信装饰', '华瑞生物', '清源环保', '锦程教育'];
        $industries = ['互联网', '制造业', '教育培训', '医疗健康', '建筑工程', '批发零售', '物流运输', '金融保险'];
        $regions    = ['北京', '上海', '广州', '深圳', '杭州', '成都', '武汉', '西安', '南京', '苏州'];
        $channels   = config('business.channels', []);
        $statuses   = ['new', 'following', 'following', 'intent', 'intent', 'deal', 'invalid'];
        $priorities = ['low', 'medium', 'medium', 'high', 'urgent'];
        $intents    = ['A', 'B', 'B', 'C', 'C', 'D'];
        $followTypes = config('business.follow_types', ['电话']);
        // 演示号码为「模拟号码」：真实运营商号段前缀 + 固定「00」标记位 + 随机尾号。
        // 前缀保持真实，号码归属地会自然分散到多个省份，便于验证归属地识别与统计；
        // 「00」标记位让号码明显区别于真实用户（如 138 00XX XXXX），避免误拨骚扰真实号码。
        $phonePrefixes = [
            '138', '139', '137', '136', '135', '150', '151', '152', '158', '159',
            '187', '182', '198', '186', '185', '130', '131', '132', '176', '133',
            '189', '180', '177', '199', '172', '178', '191', '193', '195', '197',
        ];
        $usedPhones = [];

        $statusFlow = ['new', 'following', 'intent', 'deal'];

        for ($i = 0; $i < 80; $i++) {
            $name    = $surnames[array_rand($surnames)] . $givens[array_rand($givens)];
            $company = $companies[array_rand($companies)] . (random_int(1, 9)) . '分公司';
            // 60% 客资集中在近 30 天，便于报表默认区间展示趋势
            $daysAgo = random_int(1, 100) <= 60 ? random_int(0, 29) : random_int(30, 75);
            $createdAt = date('Y-m-d H:i:s', time() - $daysAgo * 86400 - random_int(0, 86400));

            // 约 22% 客资停留在公海池
            $inPool = random_int(1, 100) <= 22;
            $owner  = $inPool ? null : $salesIds[array_rand($salesIds)];
            $status = $inPool ? 'pool' : $statuses[array_rand($statuses)];

            $ownerDept = null;
            if ($owner) {
                $ownerRow = Database::one('SELECT department_id FROM users WHERE id = ?', [$owner]);
                $ownerDept = $ownerRow ? (int) $ownerRow['department_id'] : null;
            }

            // 模拟号码：号段前缀 + 00 + 6 位随机尾号，文件内去重避免演示数据撞号
            do {
                $phone = $phonePrefixes[array_rand($phonePrefixes)]
                    . '00' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while (isset($usedPhones[$phone]));
            $usedPhones[$phone] = true;
            $area  = PhoneArea::lookup($phone);

            $customerId = Database::insert('customers', [
                'name'           => $name,
                'contact'        => $name,
                'phone'          => $phone,
                'phone_province' => $area['province'] ?? null,
                'phone_city'     => $area['city'] ?? null,
                'wechat'         => 'wx_' . strtolower(bin2hex(random_bytes(4))),
                'email'          => 'user' . $i . '@example.com',
                'company'        => $company,
                'industry'       => $industries[array_rand($industries)],
                'region'         => $regions[array_rand($regions)],
                'source'         => $channels ? $channels[array_rand($channels)] : null,
                'intent'         => $intents[array_rand($intents)],
                'status'         => $status,
                'priority'       => $priorities[array_rand($priorities)],
                'deal_amount'    => $status === 'deal' ? random_int(20, 200) * 1000 : null,
                'assigned_to'    => $owner,
                'assigned_at'    => $owner ? $createdAt : null,
                'department_id'  => $ownerDept,
                'last_follow_at' => null,
                'next_follow_at' => null,
                'follow_count'   => 0,
                'created_by'     => $owner ?: 1,
                'remark'         => '演示数据，来源渠道：' . ($channels ? $channels[array_rand($channels)] : '未知'),
                'created_at'     => $createdAt,
                'updated_at'     => $createdAt,
            ]);

            Database::insert('customer_logs', [
                'customer_id'   => $customerId,
                'action'        => 'create',
                'from_user'     => null,
                'to_user'       => $owner,
                'from_status'   => null,
                'to_status'     => $status,
                'operator_id'   => 1,
                'operator_name' => '系统管理员',
                'reason'        => '演示数据初始化',
                'created_at'    => $createdAt,
            ]);

            if ($owner && $status !== 'pool') {
                $followCount = random_int(0, 4);
                $lastFollow = null;
                for ($f = 0; $f < $followCount; $f++) {
                    $followAt = date('Y-m-d H:i:s', strtotime($createdAt) + ($f + 1) * random_int(1, 12) * 86400);
                    if (strtotime($followAt) > time()) {
                        break;
                    }
                    $lastFollow = $followAt;
                    Database::insert('followups', [
                        'customer_id'    => $customerId,
                        'user_id'        => $owner,
                        'follow_at'      => $followAt,
                        'follow_type'    => $followTypes[array_rand($followTypes)],
                        'status_after'   => $statusFlow[min($f + 1, count($statusFlow) - 1)],
                        'intent'         => $intents[array_rand($intents)],
                        'source'         => $channels ? $channels[array_rand($channels)] : null,
                        'content'        => '已与客户电话沟通，介绍了产品方案与报价，客户表示需要内部讨论后再确认。',
                        'next_follow_at' => date('Y-m-d H:i:s', strtotime($followAt) + 3 * 86400),
                        'created_at'     => $followAt,
                    ]);
                }
                if ($lastFollow) {
                    $next = date('Y-m-d H:i:s', strtotime($lastFollow) + random_int(1, 10) * 86400);
                    Database::update('customers', [
                        'last_follow_at' => $lastFollow,
                        'next_follow_at' => $next,
                        'follow_count'   => $followCount,
                        'updated_at'     => $lastFollow,
                    ], 'id = ?', [$customerId]);
                } else {
                    Database::update('customers', [
                        'next_follow_at' => date('Y-m-d H:i:s', strtotime($createdAt) + 2 * 86400),
                    ], 'id = ?', [$customerId]);
                }
            }
        }
        $log[] = '✔ 生成 80 条演示客资与跟进记录';
    }

    /** 演示账号用户名列表 */
    public const DEMO_USERNAMES = ['manager01', 'manager02', 'sales01', 'sales02', 'sales03', 'sales04'];

    /**
     * 当前数据库中是否仍存在演示账号或演示客资
     */
    public static function hasDemoData(): bool
    {
        if (!self::isInstalled()) {
            return false;
        }
        try {
            $placeholders = implode(',', array_fill(0, count(self::DEMO_USERNAMES), '?'));
            $uCnt = (int) Database::value("SELECT COUNT(*) FROM users WHERE username IN ({$placeholders})", self::DEMO_USERNAMES, 0);
            if ($uCnt > 0) {
                return true;
            }
            $cCnt = (int) Database::value("SELECT COUNT(*) FROM customers WHERE remark LIKE '演示数据，来源渠道：%'", [], 0);
            return $cCnt > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 精确清除演示客资（及关联跟进/日志/录音）与演示账号，不影响管理员与正式数据。
     * 演示账号名下若还有正式客资，先退回公海池；其上传的正式录音转交操作人，避免产生无主数据。
     *
     * @return array{customers:int,users:int,pooled:int}
     */
    public static function clearDemoData(?int $keepUserId = null): array
    {
        $demoUsers = self::DEMO_USERNAMES;
        $stats = ['customers' => 0, 'users' => 0, 'pooled' => 0];

        Database::transaction(function () use ($demoUsers, $keepUserId, &$stats): void {
            $rows = Database::all("SELECT id FROM customers WHERE remark LIKE '演示数据，来源渠道：%'");
            $cIds = array_map(static fn(array $r) => (int) $r['id'], $rows);
            if ($cIds) {
                $in = implode(',', array_fill(0, count($cIds), '?'));
                Database::run("DELETE FROM followups WHERE customer_id IN ({$in})", $cIds);
                Database::run("DELETE FROM customer_logs WHERE customer_id IN ({$in})", $cIds);
                Database::run("DELETE FROM call_recordings WHERE customer_id IN ({$in})", $cIds);
                Database::run("DELETE FROM customers WHERE id IN ({$in})", $cIds);
                $stats['customers'] = count($cIds);
            }
            Database::run("DELETE FROM customer_logs WHERE reason = '演示数据初始化'");

            $uPlaceholders = implode(',', array_fill(0, count($demoUsers), '?'));
            $uRows = Database::all("SELECT id FROM users WHERE username IN ({$uPlaceholders})", $demoUsers);
            $demoUserIds = array_map(static fn(array $r) => (int) $r['id'], $uRows);
            if ($keepUserId !== null && $keepUserId > 0) {
                $demoUserIds = array_values(array_diff($demoUserIds, [$keepUserId]));
            }

            if ($demoUserIds) {
                $dIn = implode(',', array_fill(0, count($demoUserIds), '?'));
                // 演示账号名下的正式客资退回公海池，避免删号后无人可见
                $ownedRows = Database::all(
                    "SELECT id, status FROM customers WHERE assigned_to IN ({$dIn})",
                    $demoUserIds
                );
                $ownedIds = array_map(static fn(array $r) => (int) $r['id'], $ownedRows);
                if ($ownedIds) {
                    $oIn = implode(',', array_fill(0, count($ownedIds), '?'));
                    Database::run(
                        "UPDATE customers SET assigned_to = NULL, assigned_at = NULL, department_id = NULL, status = 'pool', deal_amount = NULL, updated_at = ?
                         WHERE id IN ({$oIn})",
                        array_merge([now()], $ownedIds)
                    );
                    foreach ($ownedRows as $row) {
                        Database::insert('customer_logs', [
                            'customer_id'   => (int) $row['id'],
                            'action'        => 'recycle',
                            'from_status'   => $row['status'],
                            'to_status'     => 'pool',
                            'operator_id'   => $keepUserId,
                            'operator_name' => '系统',
                            'reason'        => '清除演示数据：原演示账号已删除，客资退回公海池',
                            'created_at'    => now(),
                        ]);
                    }
                    $stats['pooled'] = count($ownedIds);
                }
                // 演示账号上传的正式录音转交操作人，避免上传人悬空后无人可查
                if ($keepUserId !== null && $keepUserId > 0) {
                    Database::run(
                        "UPDATE call_recordings SET user_id = ? WHERE user_id IN ({$dIn})",
                        array_merge([$keepUserId], $demoUserIds)
                    );
                }
            }

            $params = $demoUsers;
            $sql = "DELETE FROM users WHERE username IN ({$uPlaceholders})";
            if ($keepUserId !== null && $keepUserId > 0) {
                $sql .= ' AND id != ?';
                $params[] = $keepUserId;
            }
            $stmt = Database::run($sql, $params);
            $stats['users'] = $stmt->rowCount();
        });

        return $stats;
    }
}
