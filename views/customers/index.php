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
$canAssign  = \App\Support\Acl::can('customer.assign');
$canClaim   = \App\Support\Acl::can('customer.claim');
$canExport  = \App\Support\Acl::can('customer.export');
$canCreate  = \App\Support\Acl::can('customer.create');
$baseQuery  = query_string($filters);
$summaryTotal = array_sum($statusSummary);
?>
<div class="page-head" data-list-head>
    <h1>客资管理</h1>
    <span class="sub">共 <?= (int) $total ?> 条符合条件 · 数据范围 <?= e(\App\Support\Acl::scopeLabel()) ?><?php if ($areaIdentified > 0): ?> · 已识别号码归属地 <?= (int) $areaIdentified ?> 条<?php endif; ?></span>
    <div class="spacer"></div>
    <?php if ($canExport): ?>
        <a class="btn" href="<?= e(url('/customers/export', $baseQuery)) ?>">导出 CSV</a>
    <?php endif; ?>
    <?php if ($canCreate): ?>
        <a class="btn btn-primary" href="<?= e(url('/customers/create')) ?>">+ 录入客资</a>
    <?php endif; ?>
</div>

<div class="card" style="margin-bottom:16px" data-list-chips>
    <div class="card-body" style="padding:10px 18px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a class="btn btn-sm <?= empty($filters['status']) ? 'btn-primary' : '' ?>" href="<?= e(url('/customers', array_diff_key($baseQuery, ['status' => 1]))) ?>">
            全部 <span class="text-muted"><?= (int) $summaryTotal ?></span>
        </a>
        <?php foreach ($options['statuses'] as $key => $meta): ?>
            <a class="btn btn-sm <?= ($filters['status'] ?? '') === $key ? 'btn-primary' : '' ?>"
               href="<?= e(url('/customers', array_merge($baseQuery, ['status' => $key]))) ?>">
                <?= e($meta['label']) ?> <span class="text-muted"><?= (int) ($statusSummary[$key] ?? 0) ?></span>
            </a>
        <?php endforeach; ?>
        <div class="spacer"></div>
        <a class="btn btn-sm <?= ($filters['scope'] ?? '') === 'mine' ? 'btn-primary' : '' ?>" href="<?= e(url('/customers', array_merge($baseQuery, ['scope' => 'mine']))) ?>">只看我的</a>
        <a class="btn btn-sm <?= ($filters['scope'] ?? '') === 'stalled' ? 'btn-primary' : '' ?>" href="<?= e(url('/customers', array_merge($baseQuery, ['scope' => 'stalled']))) ?>">超期未跟进</a>
        <a class="btn btn-sm" href="<?= e(url('/customers')) ?>">重置</a>
    </div>

    <?php
    // 归属地筛选默认收起，避免常驻占用界面；仅在已选中地区时自动展开并回显条件
    $currentProvince = (string) ($filters['province'] ?? '');
    $currentCity     = (string) ($filters['city'] ?? '');
    $areaActive      = $currentProvince !== '' || $currentCity !== '';
    $areaQuery       = array_diff_key($baseQuery, ['province' => 1, 'city' => 1]);
    ?>
    <?php if ($provinceStats): ?>
        <details class="area-panel"<?= $areaActive ? ' open' : '' ?>>
            <summary>
                <span class="area-panel-name">号码归属地</span>
                <?php if ($areaActive): ?>
                    <span class="area-panel-current"><?= e($currentProvince !== '' ? $currentProvince : '全部省份') ?><?= $currentCity !== '' ? ' · ' . e($currentCity) : '' ?></span>
                <?php else: ?>
                    <span class="area-panel-hint"><?= count($provinceStats) ?> 个省份 / <?= (int) $areaIdentified ?> 条已识别</span>
                <?php endif; ?>
            </summary>
            <div class="area-panel-body">
                <div class="area-chips-row">
                    <span class="chip-title">省份</span>
                    <a class="btn btn-sm <?= $currentProvince === '' ? 'btn-primary' : '' ?>"
                       href="<?= e(url('/customers', $areaQuery)) ?>">
                        全部 <span class="text-muted"><?= (int) $areaIdentified ?></span>
                    </a>
                    <?php foreach ($provinceStats as $province => $count): ?>
                        <a class="btn btn-sm <?= $currentProvince === (string) $province ? 'btn-primary' : '' ?>"
                           href="<?= e(url('/customers', array_merge($areaQuery, ['province' => $province]))) ?>">
                            <?= e($province) ?> <span class="text-muted"><?= (int) $count ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if ($currentProvince !== '' && !empty($cityStats[$currentProvince])): ?>
                    <div class="area-chips-row">
                        <span class="chip-title">城市</span>
                        <a class="btn btn-sm <?= $currentCity === '' ? 'btn-primary' : '' ?>"
                           href="<?= e(url('/customers', array_merge($areaQuery, ['province' => $currentProvince]))) ?>">不限</a>
                        <?php foreach ($cityStats[$currentProvince] as $city => $count): ?>
                            <a class="btn btn-sm <?= $currentCity === (string) $city ? 'btn-primary' : '' ?>"
                               href="<?= e(url('/customers', array_merge($areaQuery, ['province' => $currentProvince, 'city' => $city]))) ?>">
                                <?= e($city) ?> <span class="text-muted"><?= (int) $count ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </details>
    <?php endif; ?>
</div>

<form class="filter-bar" method="get" action="<?= e(url('/customers')) ?>" data-autosubmit>
    <div class="f-item grow">
        <label>关键字</label>
        <input type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="客户姓名 / 电话 / 公司 / 微信">
    </div>
    <div class="f-item">
        <label>优先级</label>
        <select name="priority">
            <option value="">全部</option>
            <?php foreach ($options['priorities'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['priority'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>渠道来源</label>
        <select name="source">
            <option value="">全部</option>
            <?php foreach ($options['channels'] as $channel): ?>
                <option value="<?= e($channel) ?>" <?= ($filters['source'] ?? '') === $channel ? 'selected' : '' ?>><?= e($channel) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>客户意向</label>
        <select name="intent">
            <option value="">全部</option>
            <?php foreach ($options['intents'] as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= ($filters['intent'] ?? '') === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-item">
        <label>跟进人</label>
        <select name="assigned_to">
            <option value="">全部</option>
            <option value="none" <?= ($filters['assigned_to'] ?? '') === 'none' ? 'selected' : '' ?>>（未分配 / 公海）</option>
            <?php foreach ($users as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) ($filters['assigned_to'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($departments): ?>
        <div class="f-item">
            <label>所属部门</label>
            <select name="department_id">
                <option value="">全部</option>
                <?php foreach ($departments as $id => $name): ?>
                    <option value="<?= (int) $id ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="f-item">
        <label>录入日期起</label>
        <input type="date" name="created_from" value="<?= e($filters['created_from'] ?? '') ?>">
    </div>
    <div class="f-item">
        <label>录入日期止</label>
        <input type="date" name="created_to" value="<?= e($filters['created_to'] ?? '') ?>">
    </div>
    <div class="f-item">
        <label>下次跟进起</label>
        <input type="date" name="next_from" value="<?= e($filters['next_from'] ?? '') ?>">
    </div>
    <div class="f-item">
        <label>下次跟进止</label>
        <input type="date" name="next_to" value="<?= e($filters['next_to'] ?? '') ?>">
    </div>
    <div class="f-item">
        <label>排序</label>
        <select name="sort">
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
    <div class="f-actions">
        <?php /* 隐藏的提交按钮：条件变化即自动刷新，这里只为保留「回车提交」与无脚本兜底 */ ?>
        <button type="submit" class="visually-hidden">查询</button>
        <span class="live-hint">条件变更后自动刷新</span>
        <a class="btn" href="<?= e(url('/customers')) ?>">清空</a>
    </div>
</form>

<div class="card" data-list-results>
    <div class="card-body tight">
        <?php if (!$items): ?>
            <div class="empty"><div class="big">📇</div>没有符合条件的客资</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th class="nowrap col-grow">客户</th>
                        <th class="nowrap">联系方式</th>
                        <th class="nowrap">渠道来源</th>
                        <th class="nowrap">状态</th>
                        <th class="nowrap">优先级</th>
                        <th class="nowrap">意向</th>
                        <th class="nowrap">跟进人</th>
                        <th class="nowrap">最近跟进</th>
                        <th class="nowrap">下次跟进</th>
                        <th class="nowrap">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $row): ?>
                        <tr>
                            <td class="col-grow">
                                <div class="cell-main"><a href="<?= e(url('/customers/' . $row['id'])) ?>"><?= e($row['name']) ?></a></div>
                                <div class="cell-sub"><?= e($row['company'] ?: '—') ?> · #<?= (int) $row['id'] ?></div>
                            </td>
                            <td class="nowrap">
                                <div><?= e($row['phone'] ?: '—') ?></div>
                                <?php $rowArea = area_label($row['phone_province'] ?? null, $row['phone_city'] ?? null); ?>
                                <?php if ($rowArea): ?>
                                    <div class="cell-sub">
                                        <span class="area-tag" title="<?= e(area_detail($row['phone']) ?? '') ?>"><?= e($rowArea) ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($row['wechat'])): ?>
                                    <div class="cell-sub">微信 <?= e($row['wechat']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="nowrap"><span class="tag"><?= e($row['source'] ?: '未填写') ?></span></td>
                            <td class="nowrap"><?= badge('statuses', $row['status']) ?></td>
                            <td class="nowrap"><?= badge('priorities', $row['priority']) ?></td>
                            <td class="nowrap"><?= badge('intents', $row['intent']) ?></td>
                            <td class="nowrap">
                                <?php if ($row['owner_name']): ?>
                                    <?= e($row['owner_name']) ?>
                                    <div class="cell-sub"><?= e($row['department_name'] ?: '') ?></div>
                                <?php else: ?>
                                    <span class="text-muted">公海池</span>
                                <?php endif; ?>
                            </td>
                            <td class="nowrap text-muted"><?= e(human_time($row['last_follow_at'])) ?></td>
                            <td class="nowrap <?= is_overdue($row['next_follow_at']) ? 'text-danger' : 'text-muted' ?>">
                                <?= e($row['next_follow_at'] ? substr((string) $row['next_follow_at'], 0, 16) : '—') ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <a class="btn btn-sm" href="<?= e(url('/customers/' . $row['id'])) ?>">详情</a>
                                    <?php if (!$row['assigned_to'] && $canClaim): ?>
                                        <form method="post" action="<?= e(url('/customers/' . $row['id'] . '/claim')) ?>"
                                              style="margin:0" data-ajax="list">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-primary" type="submit">领取</button>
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
