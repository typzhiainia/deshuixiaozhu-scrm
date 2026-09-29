<?php
/**
 * 员工管理
 */
$baseQuery = query_string($filters);
$activeCount = 0;
foreach ($items as $row) {
    if ((int) $row['status'] === 1) { $activeCount++; }
}
$isDeptScope = \App\Support\Acl::scope() === \App\Support\Acl::SCOPE_DEPT;
?>
<div class="kit-page-head" data-list-head>
    <h1>员工管理</h1>
    <span class="kit-sub">共 <?= (int) $total ?> 名员工 · <?= $isDeptScope ? '仅可管理本部门员工' : '管理全部员工账号与分配权限' ?></span>
    <div class="kit-spacer"></div>
</div>

<div class="kit-grid kit-grid-4" style="margin-bottom:16px" data-list-chips>
    <div class="kit-stat kit-primary"><div class="kit-label">员工总数</div><div class="kit-value"><?= (int) $total ?></div><div class="kit-hint">当前筛选结果</div></div>
    <div class="kit-stat kit-success"><div class="kit-label">启用中</div><div class="kit-value"><?= $activeCount ?></div><div class="kit-hint">停用后无法登录</div></div>
    <div class="kit-stat kit-violet"><div class="kit-label">部门数量</div><div class="kit-value"><?= count($deptStats) ?></div><div class="kit-hint">支持按部门划分数据范围</div></div>
    <div class="kit-stat kit-warning"><div class="kit-label">角色数量</div><div class="kit-value"><?= count($roles) ?></div><div class="kit-hint">可在「角色权限」中配置</div></div>
</div>

<div class="kit-grid kit-grid-side">
    <div>
        <div class="kit-card">
            <div class="kit-card-head">
                <span>新增员工</span>
                <div class="kit-spacer"></div>
                <span class="kit-text-muted" style="font-size:12.5px">账号初始密码可由员工登录后自行修改</span>
            </div>
            <div class="kit-card-body">
                <?php if (!empty($errors)): ?>
                    <div class="kit-alert kit-alert-error"><?= e(implode('；', $errors)) ?></div>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/users')) ?>" data-ajax="list">
                    <?= csrf_field() ?>
                    <div class="kit-form-grid">
                        <div class="kit-form-group">
                            <label>登录账号 <span class="kit-req">*</span></label>
                            <input class="kit-form-control" type="text" name="username" value="<?= e(old('username')) ?>" placeholder="字母 / 数字 / 下划线" required type="text" name="username" value="<?= e(old('username')) ?>" placeholder="字母 / 数字 / 下划线" required>
                        </div>
                        <div class="kit-form-group">
                            <label>员工姓名 <span class="kit-req">*</span></label>
                            <input class="kit-form-control" type="text" name="real_name" value="<?= e(old('real_name')) ?>" required maxlength="30" type="text" name="real_name" value="<?= e(old('real_name')) ?>" required maxlength="30">
                        </div>
                        <div class="kit-form-group">
                            <label>初始密码 <span class="kit-req">*</span></label>
                            <input class="kit-form-control" type="password" name="password" required minlength="6" placeholder="至少 6 位" type="password" name="password" required minlength="6" placeholder="至少 6 位">
                        </div>
                        <div class="kit-form-group">
                            <label>所属角色 <span class="kit-req">*</span></label>
                            <select class="kit-form-select" name="role_id" required name="role_id" required>
                                <option value="">请选择角色</option>
                                <?php foreach ($roles as $id => $name): ?>
                                    <option value="<?= (int) $id ?>" <?= (string) old('role_id') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="kit-form-group">
                            <label>所属部门</label>
                            <select class="kit-form-select" name="department_id" <?= $isDeptScope ? 'disabled' : '' ?> name="department_id" <?= $isDeptScope ? 'disabled' : '' ?>>
                                <option value="">未分配</option>
                                <?php foreach ($departments as $id => $name): ?>
                                    <option value="<?= (int) $id ?>" <?= (string) old('department_id') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isDeptScope): ?>
                                <div class="kit-chart-tip">按您的权限，新员工将归属您所在部门</div>
                            <?php endif; ?>
                        </div>
                        <div class="kit-form-group">
                            <label>手机号</label>
                            <input class="kit-form-control" type="text" name="phone" value="<?= e(old('phone')) ?>" maxlength="20" type="text" name="phone" value="<?= e(old('phone')) ?>" maxlength="20">
                        </div>
                        <div class="kit-form-group">
                            <label>邮箱</label>
                            <input class="kit-form-control" type="email" name="email" value="<?= e(old('email')) ?>" maxlength="100" type="email" name="email" value="<?= e(old('email')) ?>" maxlength="100">
                        </div>
                        <div class="kit-form-group">
                            <label>每日领取上限</label>
                            <input class="kit-form-control" type="number" name="max_claim_per_day" value="<?= e(old('max_claim_per_day', '')) ?>" min="0" max="200" placeholder="留空使用系统默认" type="number" name="max_claim_per_day" value="<?= e(old('max_claim_per_day', '')) ?>" min="0" max="200" placeholder="留空使用系统默认">
                            <div class="kit-chart-tip">系统默认 <?= (int) config('business.claim_limit_per_day', 5) ?> 条/天</div>
                        </div>
                        <div class="kit-form-group">
                            <label>账号状态</label>
                            <select class="kit-form-select" name="status" name="status">
                                <option value="1">启用</option>
                                <option value="0">停用</option>
                            </select>
                        </div>
                        <div class="kit-full">
                            <button class="kit-btn kit-btn-primary" type="submit">创建员工账号</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <form class="kit-filter-bar" method="get" action="<?= e(url('/users')) ?>" data-autosubmit>
            <div class="kit-f-item kit-grow">
                <label>关键字</label>
                <input class="kit-form-control" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="账号 / 姓名 / 手机号" type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="账号 / 姓名 / 手机号">
            </div>
            <div class="kit-f-item">
                <label>部门</label>
                <select class="kit-form-select" name="department_id" name="department_id">
                    <option value="">全部</option>
                    <?php foreach ($departments as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="kit-f-item">
                <label>角色</label>
                <select class="kit-form-select" name="role_id" name="role_id">
                    <option value="">全部</option>
                    <?php foreach ($roles as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= (string) ($filters['role_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="kit-f-item">
                <label>状态</label>
                <select class="kit-form-select" name="status" name="status">
                    <option value="">全部</option>
                    <option value="1" <?= (string) ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>启用</option>
                    <option value="0" <?= (string) ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>停用</option>
                </select>
            </div>
            <div class="kit-f-actions">
                <button class="kit-btn kit-visually-hidden" type="submit">查询</button>
                <span class="kit-live-hint">条件变更后自动刷新</span>
                <a class="kit-btn" href="<?= e(url('/users')) ?>">清空</a>
            </div>
        </form>

        <div class="kit-card" data-list-results>
            <div class="kit-card-body kit-tight">
                <?php if (!$items): ?>
                    <div class="kit-empty"><div class="kit-big">👥</div>暂无员工</div>
                <?php else: ?>
                    <div class="kit-table-wrap">
                        <table class="kit-table">
                            <thead>
                            <tr>
                                <th class="kit-nowrap kit-col-grow">员工</th>
                                <th class="kit-nowrap">部门 / 角色</th>
                                <th class="kit-nowrap">联系方式</th>
                                <th class="kit-nowrap">客资 / 成交</th>
                                <th class="kit-nowrap">状态</th>
                                <th class="kit-nowrap">最后登录</th>
                                <th class="kit-nowrap">操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($items as $row): ?>
                                <tr>
                                    <td class="kit-nowrap kit-col-grow">
                                        <div class="kit-cell-main"><?= e($row['real_name']) ?></div>
                                        <div class="kit-cell-sub"><?= e($row['username']) ?></div>
                                    </td>
                                    <td class="kit-nowrap">
                                        <?= e($row['department_name'] ?: '未分配') ?>
                                        <div class="kit-cell-sub"><?= e($row['role_name'] ?? '—') ?></div>
                                    </td>
                                    <td>
                                        <?= e($row['phone'] ?: '—') ?>
                                        <div class="kit-cell-sub"><?= e($row['email'] ?: '') ?></div>
                                    </td>
                                    <td class="kit-nowrap kit-mono">
                                        <?= (int) $row['customer_count'] ?> / <span class="kit-text-success"><?= (int) $row['deal_count'] ?></span>
                                    </td>
                                    <td class="kit-nowrap">
                                        <?= (int) $row['status'] === 1
                                            ? '<span class="kit-badge kit-badge-success">启用</span>'
                                            : '<span class="kit-badge kit-badge-danger">停用</span>' ?>
                                    </td>
                                    <td class="kit-nowrap kit-text-muted"><?= e(human_time($row['last_login_at'])) ?></td>
                                    <td class="kit-nowrap">
                                        <div class="kit-actions">
                                            <details class="kit-inline-form">
                                                <summary class="kit-btn kit-btn-sm">编辑</summary>
                                                <div style="position:absolute;right:0;z-index:30;background:#fff;border:1px solid #dadce0;border-radius:16px;padding:18px;width:430px;max-width:min(430px,calc(100vw - 48px));box-shadow:0 4px 8px 3px rgba(60,64,67,.15),0 1px 3px rgba(60,64,67,.3);margin-top:6px">
                                                    <form method="post" action="<?= e(url('/users/' . $row['id'])) ?>" data-ajax="list">
                                                        <?= csrf_field() ?>
                                                        <div class="kit-form-grid">
                                                            <div class="kit-form-group">
                                                                <label>姓名</label>
                                                                <input class="kit-form-control" type="text" name="real_name" value="<?= e($row['real_name']) ?>" required type="text" name="real_name" value="<?= e($row['real_name']) ?>" required>
                                                            </div>
                                                            <div class="kit-form-group">
                                                                <label>重置密码</label>
                                                                <input class="kit-form-control" type="password" name="password" placeholder="留空则不修改" type="password" name="password" placeholder="留空则不修改">
                                                            </div>
                                                            <div class="kit-form-group">
                                                                <label>角色</label>
                                                                <select class="kit-form-select" name="role_id" name="role_id">
                                                                    <?php foreach ($roles as $id => $name): ?>
                                                                        <option value="<?= (int) $id ?>" <?= (int) $row['role_id'] === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="kit-form-group">
                                                                <label>部门</label>
                                                                <select class="kit-form-select" name="department_id" name="department_id">
                                                                    <option value="">未分配</option>
                                                                    <?php foreach ($departments as $id => $name): ?>
                                                                        <option value="<?= (int) $id ?>" <?= (int) $row['department_id'] === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="kit-form-group">
                                                                <label>手机号</label>
                                                                <input class="kit-form-control" type="text" name="phone" value="<?= e($row['phone']) ?>" type="text" name="phone" value="<?= e($row['phone']) ?>">
                                                            </div>
                                                            <div class="kit-form-group">
                                                                <label>邮箱</label>
                                                                <input class="kit-form-control" type="email" name="email" value="<?= e($row['email']) ?>" type="email" name="email" value="<?= e($row['email']) ?>">
                                                            </div>
                                                            <div class="kit-form-group">
                                                                <label>每日领取上限</label>
                                                                <input class="kit-form-control" type="number" name="max_claim_per_day" value="<?= e($row['max_claim_per_day']) ?>" min="0" placeholder="默认" type="number" name="max_claim_per_day" value="<?= e($row['max_claim_per_day']) ?>" min="0" placeholder="默认">
                                                            </div>
                                                            <div class="kit-form-group">
                                                                <label>状态</label>
                                                                <select class="kit-form-select" name="status" name="status">
                                                                    <option value="1" <?= (int) $row['status'] === 1 ? 'selected' : '' ?>>启用</option>
                                                                    <option value="0" <?= (int) $row['status'] === 0 ? 'selected' : '' ?>>停用</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="kit-d-flex kit-align-center kit-gap-2 kit-mt-4">
                                                            <button class="kit-btn kit-btn-primary kit-btn-sm" type="submit">保存</button>
                                                            <button class="kit-btn kit-btn-sm" type="button" onclick="this.closest('details').removeAttribute('open')">取消</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </details>

                                            <form method="post" action="<?= e(url('/users/' . $row['id'] . '/toggle')) ?>" style="margin:0" data-ajax="list">
                                                <?= csrf_field() ?>
                                                <button class="kit-btn kit-btn-sm" type="submit"><?= (int) $row['status'] === 1 ? '停用' : '启用' ?></button>
                                            </form>

                                            <form method="post" action="<?= e(url('/users/' . $row['id'] . '/reset-password')) ?>" style="margin:0"
                                                  data-ajax="list"
                                                  data-confirm="确认将该员工密码重置为 123456？" data-confirm-title="重置密码"
                                                  data-confirm-ok="重置" data-confirm-danger>
                                                <?= csrf_field() ?>
                                                <button class="kit-btn kit-btn-sm kit-btn-danger" type="submit">重置密码</button>
                                            </form>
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
    </div>

    <div>
        <div class="kit-card">
            <div class="kit-card-head"><span>员工客资负载</span></div>
            <div class="kit-card-body">
                <div class="kit-kv-list">
                    <?php if (!$loadStats): ?>
                        <div class="kit-text-muted">暂无数据</div>
                    <?php else: ?>
                        <?php foreach ($loadStats as $s): ?>
                            <div class="kit-kv">
                                <span class="kit-k">
                                    <?= e($s['real_name']) ?>
                                    <span class="kit-text-muted" style="font-size:12px">· <?= e($s['department_name'] ?: '未分部门') ?></span>
                                </span>
                                <span class="kit-v"><?= (int) $s['total'] ?> 条 <span class="kit-text-muted" style="font-weight:400">/ 进行中 <?= (int) $s['active'] ?></span></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="kit-card">
            <div class="kit-card-head"><span>部门概览</span></div>
            <div class="kit-card-body">
                <div class="kit-kv-list">
                    <?php foreach ($deptStats as $d): ?>
                        <div class="kit-kv">
                            <span class="kit-k"><?= e($d['name']) ?></span>
                            <span class="kit-v"><?= (int) $d['user_count'] ?> 人 / <?= (int) $d['customer_count'] ?> 客资</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
