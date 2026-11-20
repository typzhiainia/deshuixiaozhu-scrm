<?php
/**
 * 客资列表
 *
 * @var array $items
 * @var int $total
 * @var int $page
 * @var int $pages
 * @var array $filters
 * @var array $statusSummary
 * @var array $options
 * @var array $users
 * @var array $departments
 */
$canAssign   = \App\Support\Acl::can('customer.assign');
$canClaim    = \App\Support\Acl::can('customer.claim');
$canExport   = \App\Support\Acl::can('customer.export');
$canImport   = \App\Support\Acl::can('customer.import');
$canRecycle  = \App\Support\Acl::can('customer.recycle');
$canCreate   = \App\Support\Acl::can('customer.create');
$canBulk     = $canAssign || $canRecycle || \App\Support\Acl::canAny(['customer.edit', 'customer.delete']);
$baseQuery  = query_string($filters);
$summaryTotal = array_sum($statusSummary);
?>
<div class="kit-page-head" data-list-head>
    <h1>客资管理</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 条符合条件 · 数据范围 <?= e(\App\Support\Acl::scopeLabel()) ?><?php if ($areaIdentified > 0): ?> · 已识别号码归属地 <?= (int) $areaIdentified ?> 条<?php endif; ?></span>
    <div class="kit-spacer"></div>
    <?php if ($canExport): ?>
        <a class="kit-btn" href="<?= e(url('/customers/export', $baseQuery)) ?>">导出 CSV</a>
    <?php endif; ?>
    <?php if ($canImport): ?>
        <a class="kit-btn" href="<?= e(url('/customers/import')) ?>">批量导入</a>
    <?php endif; ?>
    <?php if ($canCreate): ?>
        <a class="kit-btn kit-btn-primary" href="<?= e(url('/customers/create')) ?>">+ 录入客资</a>
    <?php endif; ?>
</div>

<div class="kit-card" style="margin-bottom:16px" data-list-chips>
    <div class="kit-card-body" style="padding:10px 18px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a class="kit-btn kit-btn-sm <?= empty($filters['status']) ? 'kit-btn-primary' : '' ?>" href="<?= e(url('/customers', array_diff_key($baseQuery, ['status' => 1]))) ?>">
            全部 <span class="kit-text-muted"><?= (int) $summaryTotal ?></span>
        </a>
        <?php foreach ($options['statuses'] as $key => $meta): ?>
            <a class="kit-btn kit-btn-sm <?= ($filters['status'] ?? '') === $key ? 'kit-btn-primary' : '' ?>"
               href="<?= e(url('/customers', array_merge($baseQuery, ['status' => $key]))) ?>">
                <?= e($meta['label']) ?> <span class="kit-text-muted"><?= (int) ($statusSummary[$key] ?? 0) ?></span>
            </a>
        <?php endforeach; ?>
        <div class="kit-spacer"></div>
        <a class="kit-btn kit-btn-sm <?= ($filters['scope'] ?? '') === 'mine' ? 'kit-btn-primary' : '' ?>" href="<?= e(url('/customers', array_merge($baseQuery, ['scope' => 'mine']))) ?>">只看我的</a>
        <a class="kit-btn kit-btn-sm <?= ($filters['scope'] ?? '') === 'stalled' ? 'kit-btn-primary' : '' ?>" href="<?= e(url('/customers', array_merge($baseQuery, ['scope' => 'stalled']))) ?>">超期未跟进</a>
        <a class="kit-btn kit-btn-sm" href="<?= e(url('/customers')) ?>">重置</a>
    </div>
</div>

<form class="kit-filter-bar" method="get" action="<?= e(url('/customers')) ?>" data-autosubmit>
    <div class="kit-f-item kit-grow">
        <label>关键字</label>
        <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 电话 / 公司 / 微信" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 电话 / 公司 / 微信">
    </div>
    <div class="kit-f-item">
        <label>优先级</label>
        <select class="kit-form-select" name="priority" name="priority">
            <option value="">全部</option>
            <?php foreach ($options['priorities'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['priority'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>渠道来源</label>
        <select class="kit-form-select" name="source" name="source">
            <option value="">全部</option>
            <?php foreach ($options['channels'] as $channel): ?>
                <option value="<?= e($channel) ?>" <?= ($filters['source'] ?? '') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>客户意向</label>
        <select class="kit-form-select" name="intent" name="intent">
            <option value="">全部</option>
            <?php foreach ($options['intents'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['intent'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="kit-f-item">
        <label>跟进人</label>
        <select class="kit-form-select" name="assigned_to" name="assigned_to">
            <option value="">全部</option>
            <?php if (\App\Support\Acl::canViewPool()): ?><option value="none" <?= ($filters['assigned_to'] ?? '') === 'none' ? 'selected' : '' ?>>（未分配 / 公海）</option><?php endif; ?>
            <?php foreach ($users as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['assigned_to'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($departments): ?>
        <div class="kit-f-item">
            <label>所属部门</label>
            <select class="kit-form-select" name="department_id" name="department_id">
                <option value="">全部</option>
                <?php foreach ($departments as $id => $name): ?>
                    <option value="<?= (int) $id ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <?php if ($provinceStats): ?>
        <div class="kit-f-item">
            <label>归属地省份</label>
            <select class="kit-form-select" name="province" data-area-province name="province" data-area-province>
                <option value="">全部</option>
                <?php foreach (array_keys($provinceStats) as $province): ?>
                    <option value="<?= e($province) ?>" <?= ($filters['province'] ?? '') === (string) $province ? 'selected' : '' ?>><?= e($province) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kit-f-item">
            <label>归属地城市</label>
            <select class="kit-form-select" name="city" data-area-city data-area-from="province" title="请先选择省份" name="city" data-area-city data-area-from="province" title="请先选择省份">
                <option value="">全部</option>
                <?php foreach ($cityStats as $province => $cities): ?>
                    <optgroup label="<?= e($province) ?>" data-area-group="<?= e($province) ?>">
                        <?php foreach (array_keys($cities) as $city): ?>
                            <option value="<?= e($city) ?>" data-area-group="<?= e($province) ?>" <?= ($filters['city'] ?? '') === (string) $city ? 'selected' : '' ?>><?= e($city) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="kit-f-item">
        <label>录入日期起</label>
        <input class="kit-form-control" type="date" name="created_from" value="<?= e($filters['created_from'] ?? '') ?>" type="date" name="created_from" value="<?= e($filters['created_from'] ?? '') ?>">
    </div>
    <div class="kit-f-item">
        <label>录入日期止</label>
        <input class="kit-form-control" type="date" name="created_to" value="<?= e($filters['created_to'] ?? '') ?>" type="date" name="created_to" value="<?= e($filters['created_to'] ?? '') ?>">
    </div>
    <div class="kit-f-item">
        <label>下次跟进起</label>
        <input class="kit-form-control" type="date" name="next_from" value="<?= e($filters['next_from'] ?? '') ?>" type="date" name="next_from" value="<?= e($filters['next_from'] ?? '') ?>">
    </div>
    <div class="kit-f-item">
        <label>下次跟进止</label>
        <input class="kit-form-control" type="date" name="next_to" value="<?= e($filters['next_to'] ?? '') ?>" type="date" name="next_to" value="<?= e($filters['next_to'] ?? '') ?>">
    </div>
    <div class="kit-f-item">
        <label>排序</label>
        <select class="kit-form-select" name="sort" name="sort">
            <?php
            $sorts = [
                'id_desc'       => '最新录入',
                'updated_desc'  => '最近更新',
                'next_asc'      => '即将跟进',
                'follow_asc'    => '最久未跟进',
                'priority_desc' => '优先级最高',
                'created_asc'   => '最早录入',
            ];
            foreach ($sorts as $key => $label):
                ?>
                <option value="<?= e($key) ?>" <?= ($filters['sort'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <input type="hidden" name="status" value="<?= e($filters['status'] ?? '') ?>">
    <input type="hidden" name="scope" value="<?= e($filters['scope'] ?? '') ?>">
    <div class="kit-f-actions">
        <?php /* 隐藏的提交按钮：条件变化即自动刷新，这里只为保留「回车提交」与无脚本兜底 */ ?>
        <button type="submit" class="kit-visually-hidden">查询</button>
        <span class="kit-live-hint">条件变更后自动刷新</span>
        <a class="kit-btn" href="<?= e(url('/customers')) ?>">清空</a>
    </div>
</form>

<?php if ($canBulk && $items): ?>
<form id="bulk-form" class="kit-card" style="margin-bottom:16px" method="post"
      action="<?= e(url('/customers/batch')) ?>" data-ajax="list">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e(url('/customers', $baseQuery)) ?>">
    <div class="kit-card-body" style="padding:10px 18px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <span class="kit-text-muted" style="font-size:13px">批量操作（先在下方勾选客资）</span>
        <select class="kit-form-select" name="action" required style="width:auto">
            <option value="">选择动作</option>
            <?php if ($canAssign): ?><option value="assign">分配给员工</option><?php endif; ?>
            <?php if ($canRecycle): ?><option value="recycle">回收至公海池</option><?php endif; ?>
            <option value="status">调整状态</option>
            <option value="priority">调整优先级</option>
        </select>
        <?php if ($canAssign): ?>
            <select class="kit-form-select" name="assigned_to" style="width:auto">
                <option value="">分配给…</option>
                <?php foreach ($users as $id => $name): ?>
                    <option value="<?= (int) $id ?>"><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <select class="kit-form-select" name="status" style="width:auto">
            <option value="">改为状态…</option>
            <?php foreach ($options['statuses'] as $key => $meta): ?>
                <?php if ($key === 'pool') { continue; } ?>
                <option value="<?= e($key) ?>"><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="kit-form-select" name="priority" style="width:auto">
            <option value="">改为优先级…</option>
            <?php foreach ($options['priorities'] as $key => $meta): ?>
                <option value="<?= e($key) ?>"><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <input class="kit-form-control" type="text" name="reason" maxlength="200" placeholder="操作说明（选填，记录日志）" style="width:180px">
        <button type="submit" class="kit-btn kit-btn-sm kit-btn-primary"
                data-confirm="确认对勾选的客资执行批量操作？将逐条校验并保留失败明细。">执行</button>
    </div>
</form>
<?php endif; ?>

<div class="kit-card" data-list-results>
    <div class="kit-card-body kit-tight">
        <?php if (!$items): ?>
            <div class="kit-empty"><div class="kit-big">📇</div>没有符合条件的客资</div>
        <?php else: ?>
            <div class="kit-table-wrap">
                <table class="kit-table">
                    <thead>
                    <tr>
                        <?php if ($canBulk): ?>
                            <th class="kit-nowrap" style="width:36px"><input type="checkbox" data-check-all=".js-bulk-check" title="全选本页"></th>
                        <?php endif; ?>
                        <th class="kit-nowrap kit-col-grow">客户</th>
                        <th class="kit-nowrap">联系方式</th>
                        <th class="kit-nowrap">渠道来源</th>
                        <th class="kit-nowrap">状态</th>
                        <th class="kit-nowrap">优先级</th>
                        <th class="kit-nowrap">意向</th>
                        <th class="kit-nowrap">跟进人</th>
                        <th class="kit-nowrap">最近跟进</th>
                        <th class="kit-nowrap">下次跟进</th>
                        <th class="kit-nowrap">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <?php if ($canBulk): ?>
                                <td class="kit-nowrap">
                                    <input type="checkbox" class="js-bulk-check" form="bulk-form" name="ids[]" value="<?= (int) $row['id'] ?>">
                                </td>
                            <?php endif; ?>
                            <td class="kit-col-grow">
                                <div class="kit-cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                <div class="kit-cell-sub"><?= e($row['company'] ?: '—') ?> · #<?= (int) $row['id'] ?></div>
                            </td>
                            <td class="kit-nowrap">
                                <div><?= e($row['phone'] ?: '—') ?></div>
                                <?php $rowArea = area_label($row['phone_province'] ?? null, $row['phone_city'] ?? null); ?>
                                <?php if ($rowArea): ?>
                                    <div class="kit-cell-sub">
                                        <span class="kit-area-tag" title="<?= e(area_detail($row['phone']) ?? '') ?>"><?= e($rowArea) ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($row['wechat'])): ?>
                                    <div class="kit-cell-sub">微信 <?= e($row['wechat']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap"><span class="kit-tag"><?= e($row['source'] ?: '未填写') ?></span></td>
                            <td class="kit-nowrap"><?= badge('statuses', $row['status']) ?></td>
                            <td class="kit-nowrap"><?= badge('priorities', $row['priority']) ?></td>
                            <td class="kit-nowrap"><?= badge('intents', $row['intent']) ?></td>
                            <td class="kit-nowrap">
                                <?php if ($row['owner_name']): ?>
                                    <?= e($row['owner_name']) ?>
                                    <div class="kit-cell-sub"><?= e($row['department_name'] ?: '') ?></div>
                                <?php else: ?>
                                    <span class="kit-text-muted">公海池</span>
                                <?php endif; ?>
                            </td>
                            <td class="kit-nowrap kit-text-muted"><?= e(human_time($row['last_follow_at'])) ?></td>
                            <td class="kit-nowrap <?= is_overdue($row['next_follow_at']) ? 'kit-text-danger' : 'kit-text-muted' ?>">
                                <?= e($row['next_follow_at'] ? substr((string) $row['next_follow_at'], 0, 16) : '—') ?>
                            </td>
                            <td>
                                <div class="kit-actions">
                                    <a class="kit-btn kit-btn-sm" href="<?= e(url('/customers/' . $row['id'])) ?>">详情</a>
                                    <?php if (!$row['assigned_to'] && $canClaim): ?>
                                        <form method="post" action="<?= e(url('/customers/' . $row['id'] . '/claim')) ?>"
                                              style="margin:0" data-ajax="list">
                                            <?= csrf_field() ?>
                                            <button class="kit-btn kit-btn-sm kit-btn-primary" type="submit">领取</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= paginate_links((int) $page, (int) $pages, $baseQuery) ?>
        <?php endif; ?>
    </div>
</div>
