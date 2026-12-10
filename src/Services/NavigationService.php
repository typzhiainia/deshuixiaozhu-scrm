<?php

namespace App\Services;

use App\Support\Acl;
use App\Support\Database;

/**
 * 侧边栏导航徽标计数服务（将数据库查询从布局视图层剥离）
 */
class NavigationService
{
    /**
     * 获取当前登录用户的侧边栏角标计数
     *
     * @param array|null $user 当前登录用户
     * @return array{poolCount: int, reminderCount: int}
     */
    public static function sidebarBadges(?array $user): array
    {
        $poolCount = 0;
        $reminderCount = 0;

        if (!$user || !Acl::can('customer.view')) {
            return [
                'poolCount'     => 0,
                'reminderCount' => 0,
            ];
        }

        if (Acl::canViewPool()) {
            $poolCount = (int) Database::value(
                'SELECT COUNT(*) FROM customers WHERE assigned_to IS NULL',
                [],
                0
            );
        }

        // 跟进提醒角标：已到/逾期未完成的计划跟进数（含数据范围）
        [$scopeSql, $scopeParams] = Acl::customerScope('customers');
        $reminderCount = (int) Database::value(
            'SELECT COUNT(*) FROM customers
             WHERE assigned_to IS NOT NULL AND next_follow_at IS NOT NULL AND next_follow_at <= ?'
            . ($scopeSql !== '' ? ' AND ' . $scopeSql : ''),
            array_merge([today() . ' 23:59:59'], $scopeParams),
            0
        );

        return [
            'poolCount'     => $poolCount,
            'reminderCount' => $reminderCount,
        ];
    }
}
