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
<div class="page-head" data-list-head>
    <h1>员工管理</h1>
    <span class="sub">共 <?= (int) $total ?> 名员工 · <?= $isDeptScope ? '仅可管理本部门员工' : '管理全部员工账号与分配权限' ?></span>
    <div class="spacer"></div>
</div>

<div class="grid grid-4" style="margin-bottom:16px" data-list-chips>
    <div class="stat blue"><div class="accent"></div><div class="label">员工总数</div><div class="value"><?= (int) $total ?></div><div class="hint">当前筛选结果</div></div>
    <div class="stat green"><div class="accent"></div><div class="label">启用中</div><div class="value"><?= $activeCount ?></div><div class="hint">停用后无法登录</div></div>
    <div class="stat violet"><div class="accent"></div><div class="label">部门数量</div><div class="value"><?= count($deptStats) ?></div><div class="hint">支持按部门划分数据范围</div></div>
    <div class="stat amber"><div class="accent"></div><div class="label">角色数量</div><div class="value"><?= count($roles) ?></div><div class="hint">可在「角色权限」中配置</div></div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card">
            <div class="card-head">
                <span>新增员工</span>
                <div class="spacer"></div>
                <span class="text-muted" style="font-size:12.5px">账号初始密码可由员工登录后自行修改</span>
            </div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error"><?= e(implode('；', $errors)) ?></div>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/users')) ?>" data-ajax="list">
                    <?= csrf_field() ?>
                    <div class="form-grid">
                        <div class="field">
                            <label>登录账号 <span class="req">*</span></label>
                            <input type="text" name="username" value="<?= e(old('username')) ?>" placeholder="字母 / 数字 / 下划线" required>
                        </div>
                        <div class="field">
                            <label>员工姓名 <span class="req">*</span></label>
                            <input type="text" name="real_name" value="<?= e(old('real_name')) ?>" required maxlength="30">
                        </div>
                        <div class="field">
                            <label>初始密码 <span class="req">*</span></label>
                            <input type="password" name="password" required minlength="6" placeholder="至少 6 位">
                        </div>
                        <div class="field">
                            <label>所属角色 <span class="req">*</span></label>
                            <select name="role_id" required>
                                <option value="">请选择角色</option>
                                <?php foreach ($roles as $id => $name): ?>
                                    <option value="<?= (int) $id ?>" <?= (string) old('role_id') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label>所属部门</label>
                            <select name="department_id" <?= $isDeptScope ? 'disabled' : '' ?>>
                                <option value="">未分配</option>
                                <?php foreach ($departments as $id => $name): ?>
                                    <option value="<?= (int) $id ?>" <?= (string) old('department_id') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isDeptScope): ?>
                                <div class="tip">按您的权限，新员工将归属您所在部门</div>
                            <?php endif; ?>
                        </div>
                        <div class="field">
                            <label>手机号</label>
                            <input type="text" name="phone" value="<?= e(old('phone')) ?>" maxlength="20">
                        </div>
                        <div class="field">
                            <label>邮箱</label>
                            <input type="email" name="email" value="<?= e(old('email')) ?>" maxlength="100">
                        </div>
                        <div class="field">
                            <label>每日领取上限</label>
                            <input type="number" name="max_claim_per_day" value="<?= e(old('max_claim_per_day', '')) ?>" min="0" max="200" placeholder="留空使用系统默认">
                            <div class="tip">系统默认 <?= (int) config('business.claim_limit_per_day', 5) ?> 条/天</div>
                        </div>
                        <div class="field">
                            <label>账号状态</label>
                            <select name="status">
                                <option value="1">启用</option>
                                <option value="0">停用</option>
                            </select>
                        </div>
                        <div class="full">
                            <button class="btn btn-primary" type="submit">创建员工账号</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <form class="filter-bar" method="get" action="<?= e(url('/users')) ?>" data-autosubmit>
            <div class="f-item grow">
                <label>关键字</label>
                <input type="search" name="keyword" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="账号 / 姓名 / 手机号">
            </div>
            <div class="f-item">
                <label>部门</label>
                <select name="department_id">
                    <option value="">全部</option>
                    <?php foreach ($departments as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="f-item">
                <label>角色</label>
                <select name="role_id">
                    <option value="">全部</option>
                    <?php foreach ($roles as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= (string) ($filters['role_id'] ?? '') === (string) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="f-item">
                <label>状态</label>
                <select name="status">
                    <option value="">全部</option>
                    <option value="1" <?= (string) ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>启用</option>
                    <option value="0" <?= (string) ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>停用</option>
                </select>
            </div>
            <div class="f-actions">
                <button class="btn visually-hidden" type="submit">查询</button>
                <span class="live-hint">条件变更后自动刷新</span>
                <a class="btn" href="<?= e(url('/users')) ?>">清空</a>
            </div>
        </form>

        <div class="card" data-list-results>
            <div class="card-body tight">
                <?php if (!$items): ?>
                    <div class="empty"><div class="big">👥</div>暂无员工</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                            <tr>
                                <th class="nowrap">员工</th>
                                <th class="nowrap">部门 / 角色</th>
                                <th class="nowrap">联系方式</th>
                                <th class="nowrap">客资 / 成交</th>
                                <th class="nowrap">状态</th>
                                <th class="nowrap">最后登录</th>
                                <th class="nowrap">操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($items as $row): ?>
                                <tr>
                                    <td class="nowrap">
                                        <div class="cell-main"><?= e($row['real_name']) ?></div>
                                        <div class="cell-sub"><?= e($row['username']) ?></div>
                                    </td>
                                    <td class="nowrap">
                                        <?= e($row['department_name'] ?: '未分配') ?>
                                        <div class="cell-sub"><?= e($row['role_name'] ?? '—') ?></div>
                                    </td>
                                    <td class="nowrap">
                                        <?= e($row['phone'] ?: '—') ?>
                                        <div class="cell-sub"><?= e($row['email'] ?: '') ?></div>
                                    </td>
                                    <td class="nowrap mono">
                                        <?= (int) $row['customer_count'] ?> / <span class="text-success"><?= (int) $row['deal_count'] ?></span>
                                    </td>
                                    <td class="nowrap">
                                        <?= (int) $row['status'] === 1
                                            ? '<span class="badge badge-green">启用</span>'
                                            : '<span class="badge badge-red">停用</span>' ?>
                                    </td>
                                    <td class="nowrap text-muted"><?= e(human_time($row['last_login_at'])) ?></td>
                                    <td class="nowrap">
                                        <div class="actions">
                                            <details class="inline-form">
                                                <summary class="btn btn-sm">编辑</summary>
                                                <div style="position:absolute;z-index:30;background:#fff;border:1px solid #dadce0;border-radius:16px;padding:18px;width:430px;box-shadow:0 4px 8px 3px rgba(60,64,67,.15),0 1px 3px rgba(60,64,67,.3);margin-top:6px">
                                                    <form method="post" action="<?= e(url('/users/' . $row['id'])) ?>" data-ajax="list">
                                                        <?= csrf_field() ?>
                                                        <div class="form-grid">
                                                            <div class="field">
                                                                <label>姓名</label>
                                                                <input type="text" name="real_name" value="<?= e($row['real_name']) ?>" required>
                                                            </div>
                                                            <div class="field">
                                                                <label>重置密码</label>
                                                                <input type="password" name="password" placeholder="留空则不修改">
                                                            </div>
                                                            <div class="field">
                                                                <label>角色</label>
                                                                <select name="role_id">
                                                                    <?php foreach ($roles as $id => $name): ?>
                                                                        <option value="<?= (int) $id ?>" <?= (int) $row['role_id'] === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="field">
                                                                <label>部门</label>
                                                                <select name="department_id">
                                                                    <option value="">未分配</option>
                                                                    <?php foreach ($departments as $id => $name): ?>
                                                                        <option value="<?= (int) $id ?>" <?= (int) $row['department_id'] === (int) $id ? 'selected' : '' ?>><?= e($name) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="field">
                                                                <label>手机号</label>
                                                                <input type="text" name="phone" value="<?= e($row['phone']) ?>">
                                                            </div>
                                                            <div class="field">
                                                                <label>邮箱</label>
                                                                <input type="email" name="email" value="<?= e($row['email']) ?>">
                                                            </div>
                                                            <div class="field">
                                                                <label>每日领取上限</label>
                                                                <input type="number" name="max_claim_per_day" value="<?= e($row['max_claim_per_day']) ?>" min="0" placeholder="默认">
                                                            </div>
                                                            <div class="field">
                                                                <label>状态</label>
                                                                <select name="status">
                                                                    <option value="1" <?= (int) $row['status'] === 1 ? 'selected' : '' ?>>启用</option>
                                                                    <option value="0" <?= (int) $row['status'] === 0 ? 'selected' : '' ?>>停用</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="flex mt-16">
                                                            <button class="btn btn-primary btn-sm" type="submit">保存</button>
                                                            <button class="btn btn-sm" type="button" onclick="this.closest('details').removeAttribute('open')">取消</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </details>

                                            <form method="post" action="<?= e(url('/users/' . $row['id'] . '/toggle')) ?>" style="margin:0" data-ajax="list">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-sm" type="submit"><?= (int) $row['status'] === 1 ? '停用' : '启用' ?></button>
                                            </form>

                                            <form method="post" action="<?= e(url('/users/' . $row['id'] . '/reset-password')) ?>" style="margin:0"
                                                  data-ajax="list"
                                                  data-confirm="确认将该员工密码重置为 123456？" data-confirm-title="重置密码"
                                                  data-confirm-ok="重置" data-confirm-danger>
                                                <?= csrf_field() ?>
                                                <button class="btn btn-sm btn-danger" type="submit">重置密码</button>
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
        <div class="card">
            <div class="card-head"><span>员工客资负载</span></div>
            <div class="card-body">
                <div class="kv-list">
                    <?php if (!$loadStats): ?>
                        <div class="text-muted">暂无数据</div>
                    <?php else: ?>
                        <?php foreach ($loadStats as $s): ?>
                            <div class="kv">
                                <span class="k">
                                    <?= e($s['real_name']) ?>
                                    <span class="text-muted" style="font-size:12px">· <?= e($s['department_name'] ?: '未分部门') ?></span>
                                </span>
                                <span class="v"><?= (int) $s['total'] ?> 条 <span class="text-muted" style="font-weight:400">/ 进行中 <?= (int) $s['active'] ?></span></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><span>部门概览</span></div>
            <div class="card-body">
                <div class="kv-list">
                    <?php foreach ($deptStats as $d): ?>
                        <div class="kv">
                            <span class="k"><?= e($d['name']) ?></span>
                            <span class="v"><?= (int) $d['user_count'] ?> 人 / <?= (int) $d['customer_count'] ?> 客资</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
