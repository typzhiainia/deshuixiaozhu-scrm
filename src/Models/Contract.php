<?php

namespace App\Models;

use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;

/**
 * 合同模型（含产品明细与到期提醒/回款汇总）
 */
class Contract extends Model
{
    protected static string $table = 'contracts';

    public const STATUS_LABELS = [
        'draft'     => '草稿',
        'active'    => '执行中',
        'completed' => '已完成',
        'cancelled' => '已作废',
    ];

    public const STATUS_TONES = [
        'draft'     => 'neutral',
        'active'    => 'primary',
        'completed' => 'success',
        'cancelled' => 'danger',
    ];

    private const JOINS = 'FROM contracts ct
        LEFT JOIN customers c ON c.id = ct.customer_id
        LEFT JOIN users u ON u.id = ct.owner_id';

    private const JOIN_SELECT = 'ct.*, c.name AS customer_name, u.real_name AS owner_name';

    public static function generateNo(): string
    {
        $prefix = 'HT-' . date('Ymd') . '-';
        $count = (int) Database::value('SELECT COUNT(*) FROM contracts WHERE contract_no LIKE ?', [$prefix . '%'], 0);
        return $prefix . str_pad((string) ($count + 1), 3, '0', STR_PAD_LEFT);
    }

    public static function scopeWhere(): array
    {
        $scope = Acl::scope();
        if ($scope === Acl::SCOPE_ALL) {
            return ['1 = 1', []];
        }
        if ($scope === Acl::SCOPE_DEPT) {
            $user = Auth::user();
            $deptId = $user ? ($user['department_id'] ?? null) : null;
            if ($deptId !== null) {
                return ['(ct.owner_id = ? OR u.department_id = ?)', [(int) $user['id'], (int) $deptId]];
            }
        }
        return ['ct.owner_id = ?', [(int) Auth::id()]];
    }

    /**
     * 判断当前登录用户是否在数据权限范围内可访问该合同
     */
    public static function canAccess(array $contract): bool
    {
        $scope = Acl::scope();
        if ($scope === Acl::SCOPE_ALL) {
            return true;
        }
        $uid = (int) Auth::id();
        $ownerId = isset($contract['owner_id']) ? (int) $contract['owner_id'] : 0;
        if ($ownerId === $uid) {
            return true;
        }
        if ($scope === Acl::SCOPE_DEPT && $ownerId > 0) {
            $user = Auth::user();
            $myDept = $user ? ($user['department_id'] ?? null) : null;
            if ($myDept !== null) {
                $ownerDept = Database::value('SELECT department_id FROM users WHERE id = ?', [$ownerId]);
                return $ownerDept !== null && (int) $ownerDept === (int) $myDept;
            }
        }
        return false;
    }

    public static function paginate(array $filters, int $page, int $perPage): array
    {
        [$scopeSql, $params] = self::scopeWhere();
        $where = [$scopeSql];

        if (!empty($filters['keyword'])) {
            $kw = '%' . trim((string) $filters['keyword']) . '%';
            $where[] = '(ct.contract_no LIKE ? OR ct.title LIKE ? OR c.name LIKE ?)';
            array_push($params, $kw, $kw, $kw);
        }
        if (!empty($filters['status'])) {
            $where[] = 'ct.status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['customer_id'])) {
            $where[] = 'ct.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }
        if (!empty($filters['expiring'])) {
            $today = date('Y-m-d');
            $soon = date('Y-m-d', strtotime('+30 days'));
            $where[] = "ct.status = 'active' AND ct.end_date IS NOT NULL AND ct.end_date >= ? AND ct.end_date <= ?";
            array_push($params, $today, $soon);
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*) ' . self::JOINS . ' WHERE ' . $whereSql, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        $items = Database::all(
            'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS
            . ' WHERE ' . $whereSql
            . ' ORDER BY ct.id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage),
            $params
        );

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function findDetail(int $id): ?array
    {
        return Database::one('SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . ' WHERE ct.id = ?', [$id]);
    }

    public static function items(int $contractId): array
    {
        return Database::all('SELECT * FROM contract_items WHERE contract_id = ? ORDER BY id ASC', [$contractId]);
    }

    public static function listByCustomer(int $customerId): array
    {
        return Database::all(
            'SELECT ' . self::JOIN_SELECT . ' ' . self::JOINS . ' WHERE ct.customer_id = ? ORDER BY ct.id DESC',
            [$customerId]
        );
    }

    public static function replaceItems(int $contractId, array $items): float
    {
        Database::delete('contract_items', 'contract_id = ?', [$contractId]);
        $sum = 0.0;
        foreach ($items as $item) {
            $price = max(0.0, round((float) ($item['unit_price'] ?? 0), 2));
            $qty = max(0.0, round((float) ($item['quantity'] ?? 1), 2));
            if ($qty <= 0 || trim((string) ($item['product_name'] ?? '')) === '') {
                continue;
            }
            $amount = round($price * $qty, 2);
            $sum += $amount;
            Database::insert('contract_items', [
                'contract_id'  => $contractId,
                'product_id'   => !empty($item['product_id']) ? (int) $item['product_id'] : null,
                'product_name' => trim((string) $item['product_name']),
                'unit'         => trim((string) ($item['unit'] ?? '套')) ?: '套',
                'unit_price'   => $price,
                'quantity'     => $qty,
                'amount'       => $amount,
            ]);
        }
        return round($sum, 2);
    }

    /** @return array{total_count:int,active_count:int,total_amount:float,paid_amount:float,unpaid_amount:float,expiring_30d:int} */
    public static function summary(): array
    {
        [$scopeSql, $params] = self::scopeWhere();
        $row = Database::one(
            "SELECT COUNT(*) AS total_count,
                    SUM(CASE WHEN ct.status = 'active' THEN 1 ELSE 0 END) AS active_count,
                    COALESCE(SUM(CASE WHEN ct.status <> 'cancelled' THEN ct.total_amount ELSE 0 END), 0) AS total_amount,
                    COALESCE(SUM(CASE WHEN ct.status <> 'cancelled' THEN ct.paid_amount ELSE 0 END), 0) AS paid_amount
             " . self::JOINS . ' WHERE ' . $scopeSql,
            $params
        ) ?: [];

        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+30 days'));
        $expiring = (int) Database::value(
            'SELECT COUNT(*) ' . self::JOINS
            . " WHERE {$scopeSql} AND ct.status = 'active' AND ct.end_date IS NOT NULL AND ct.end_date >= ? AND ct.end_date <= ?",
            array_merge($params, [$today, $soon]),
            0
        );

        $totalAmt = round((float) ($row['total_amount'] ?? 0), 2);
        $paidAmt = round((float) ($row['paid_amount'] ?? 0), 2);

        return [
            'total_count'   => (int) ($row['total_count'] ?? 0),
            'active_count'  => (int) ($row['active_count'] ?? 0),
            'total_amount'  => $totalAmt,
            'paid_amount'   => $paidAmt,
            'unpaid_amount' => max(0.0, round($totalAmt - $paidAmt, 2)),
            'expiring_30d'  => $expiring,
        ];
    }

    public static function statusBadge(string $status): string
    {
        $label = self::STATUS_LABELS[$status] ?? $status;
        $tone = self::STATUS_TONES[$status] ?? 'neutral';
        return '<span class="kit-badge kit-badge-' . e($tone) . '">' . e($label) . '</span>';
    }
}
