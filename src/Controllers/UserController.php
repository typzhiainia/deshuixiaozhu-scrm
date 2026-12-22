<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\Acl;
use App\Support\Auth;
use App\Support\Database;
use App\Support\Validator;

/**
 * 员工账号管理
 */
class UserController extends Controller
{
    public function index(): void
    {
        Acl::authorize('user.manage');

        $filters = $this->filters(['keyword', 'department_id', 'role_id', 'status']);
        $result = User::paginate($filters, $this->page(), $this->perPage());

        $this->view('users.index', [
            'title'       => '员工管理',
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'pages'       => $result['pages'],
            'filters'     => $filters,
            'departments' => Department::options(),
            'roles'       => Role::options(),
            'loadStats'   => User::loadStats(),
            'deptStats'   => Department::allWithStats(),
            'errors'      => take_errors(),
        ]);
    }

    public function edit(string $id): void
    {
        Acl::authorize('user.manage');

        $userId = (int) $id;
        $user = User::find($userId);
        if (!$user) {
            abort(404, '员工不存在。');
        }
        $this->assertManageable($user);

        $this->view('users.form', [
            'title'       => '编辑员工 · ' . $user['real_name'],
            'user'        => $user,
            'roles'       => Role::options(),
            'departments' => Department::options(),
            'isDeptScope' => Acl::scope() === Acl::SCOPE_DEPT,
            'errors'      => take_errors(),
        ]);
    }

    public function store(): void
    {
        Acl::authorize('user.manage');

        $data = [
            'username'      => (string) input('username', ''),
            'real_name'     => (string) input('real_name', ''),
            'password'      => (string) input('password', ''),
            'phone'         => (string) input('phone', ''),
            'email'         => (string) input('email', ''),
            'role_id'       => (int) input('role_id', 0),
            'department_id' => (int) input('department_id', 0),
            'max_claim_per_day' => (int) input('max_claim_per_day', 0),
            'status'        => (int) input('status', 1),
        ];

        $errors = $this->validateUser($data, true);
        if ($errors) {
            $this->redirectWithErrors('/users', $errors, $data);
        }

        $departmentId = $data['department_id'] > 0 ? $data['department_id'] : null;
        // 部门级管理者只能在本部门内新增员工
        if (Acl::scope() === Acl::SCOPE_DEPT) {
            $departmentId = Auth::user()['department_id'] !== null ? (int) Auth::user()['department_id'] : null;
        }

        $userId = User::insert([
            'username'      => $data['username'],
            'password'      => password_hash($data['password'], PASSWORD_DEFAULT),
            'real_name'     => $data['real_name'],
            'phone'         => $data['phone'] !== '' ? $data['phone'] : null,
            'email'         => $data['email'] !== '' ? $data['email'] : null,
            'role_id'       => $data['role_id'],
            'department_id' => $departmentId,
            'status'        => $data['status'] === 0 ? 0 : 1,
            'max_claim_per_day' => $data['max_claim_per_day'] > 0 ? $data['max_claim_per_day'] : null,
        ]);

        ActivityLog::operation('员工管理', '新增员工', '新增员工 ' . $data['username'] . '（' . $data['real_name'] . '）', 'user', $userId);
        flash('success', '员工账号创建成功');
        redirect('/users');
    }

    public function update(string $id): void
    {
        Acl::authorize('user.manage');

        $userId = (int) $id;
        $target = User::find($userId);
        if (!$target) {
            abort(404, '员工不存在。');
        }
        $this->assertManageable($target);

        $data = [
            'username'      => (string) input('username', $target['username']),
            'real_name'     => (string) input('real_name', ''),
            'password'      => (string) input('password', ''),
            'phone'         => (string) input('phone', ''),
            'email'         => (string) input('email', ''),
            'role_id'       => (int) input('role_id', 0),
            'department_id' => (int) input('department_id', 0),
            'max_claim_per_day' => (int) input('max_claim_per_day', 0),
            'status'        => (int) input('status', 1),
        ];

        $errors = $this->validateUser($data, false, $userId);
        if ($errors) {
            $this->redirectWithErrors('/users/' . $userId . '/edit', $errors, $data);
        }

        $departmentId = $data['department_id'] > 0 ? $data['department_id'] : null;
        // 部门级管理者不能把员工移出本部门
        if (Acl::scope() === Acl::SCOPE_DEPT) {
            $departmentId = Auth::user()['department_id'] !== null ? (int) Auth::user()['department_id'] : null;
        }

        $update = [
            'real_name'     => $data['real_name'],
            'phone'         => $data['phone'] !== '' ? $data['phone'] : null,
            'email'         => $data['email'] !== '' ? $data['email'] : null,
            'role_id'       => $data['role_id'],
            'department_id' => $departmentId,
            'status'        => $data['status'] === 0 ? 0 : 1,
            'max_claim_per_day' => $data['max_claim_per_day'] > 0 ? $data['max_claim_per_day'] : null,
        ];
        if ($data['password'] !== '') {
            $update['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }

        // 防止把自己停用或降级导致失去管理入口
        if ($userId === (int) Auth::id() && ($update['status'] === 0 || $update['role_id'] !== (int) $target['role_id'])) {
            flash('error', '不能停用或修改自己的角色');
            redirect('/users');
        }

        User::updateById($userId, $update);
        if ($data['password'] !== '' || $update['status'] === 0) {
            Auth::revokeTokens($userId);
        }

        // 同步客户归属部门
        if ($update['department_id'] !== ($target['department_id'] !== null ? (int) $target['department_id'] : null)) {
            Database::run(
                'UPDATE customers SET department_id = ?, updated_at = ? WHERE assigned_to = ?',
                [$update['department_id'], now(), $userId]
            );
        }

        ActivityLog::operation('员工管理', '编辑员工', '编辑员工 ' . $target['username'], 'user', $userId);
        flash('success', '员工信息已更新');
        redirect('/users');
    }

    public function toggle(string $id): void
    {
        Acl::authorize('user.manage');

        $userId = (int) $id;
        $target = User::find($userId);
        if (!$target) {
            abort(404, '员工不存在。');
        }
        if ($userId === (int) Auth::id()) {
            flash('error', '不能停用当前登录账号');
            redirect('/users');
        }
        $this->assertManageable($target);

        $status = (int) $target['status'] === 1 ? 0 : 1;
        User::updateById($userId, ['status' => $status]);
        if ($status === 0) {
            Auth::revokeTokens($userId);
        }
        ActivityLog::operation('员工管理', $status ? '启用员工' : '停用员工', '员工 ' . $target['username'], 'user', $userId);

        flash('success', $status === 1 ? '账号已启用' : '账号已停用');
        redirect('/users');
    }

    /**
     * 重置密码为系统默认值
     */
    public function resetPassword(string $id): void
    {
        Acl::authorize('user.manage');

        $userId = (int) $id;
        $target = User::find($userId);
        if (!$target) {
            abort(404, '员工不存在。');
        }
        $this->assertManageable($target);

        $newPassword = (string) input('new_password', '123456');
        if (mb_strlen($newPassword) < (int) config('security.password_min', 6)) {
            flash('error', '新密码长度不足');
            redirect('/users');
        }

        Auth::updatePassword($userId, $newPassword);
        ActivityLog::operation('员工管理', '重置密码', '重置员工 ' . $target['username'] . ' 的密码', 'user', $userId);
        Database::update('users', ['login_fails' => 0, 'locked_until' => null], 'id = ?', [$userId]);

        flash('success', '密码已重置为：' . $newPassword);
        redirect('/users');
    }

    /**
     * 部门级管理者只能管理本部门员工，且不能操作管理员
     */
    private function assertManageable(array $target): void
    {
        if (Acl::scope() === Acl::SCOPE_ALL) {
            return;
        }
        $myDept = Auth::user()['department_id'] !== null ? (int) Auth::user()['department_id'] : 0;
        if ($myDept === 0 || (int) $target['department_id'] !== $myDept) {
            abort(403, '您只能管理本部门的员工。');
        }
        $role = Role::find((int) $target['role_id']);
        if ($role && in_array('*', Role::permissionsOf($role), true)) {
            abort(403, '不能操作系统管理员账号。');
        }
    }

    /**
     * 校验待授予角色是否超出操作者自身权限范围（防越权提权）
     */
    private function canAssignRole(int $roleId): bool
    {
        $role = Role::find($roleId);
        if (!$role) {
            return false;
        }
        if (Acl::isSuperAdmin()) {
            return true;
        }
        $perms = Role::permissionsOf($role);
        if (in_array('*', $perms, true)) {
            return false;
        }
        if (Acl::scope() !== Acl::SCOPE_ALL && in_array('data.all', $perms, true)) {
            return false;
        }
        foreach ($perms as $perm) {
            if (!Acl::can((string) $perm)) {
                return false;
            }
        }
        return true;
    }

    private function validateUser(array $data, bool $isCreate, ?int $ignoreId = null): array
    {
        $minPassword = (int) config('security.password_min', 6);
        $validator = Validator::make($data)
            ->required('real_name', '员工姓名')
            ->length('real_name', '员工姓名', 1, 30)
            ->phone('phone', '手机号')
            ->email('email', '邮箱');

        if ($isCreate) {
            $validator->required('username', '登录账号')
                ->username('username', '登录账号')
                ->required('password', '初始密码')
                ->length('password', '初始密码', $minPassword, 50);
        } elseif ($data['password'] !== '') {
            $validator->length('password', '密码', $minPassword, 50);
        }

        $errors = $validator->errors();

        if ($isCreate && !empty($data['username']) && User::findByUsername((string) $data['username'])) {
            $errors['username'] = '登录账号已存在';
        }
        if (empty($data['role_id']) || !isset(Role::options()[(int) $data['role_id']])) {
            $errors['role_id'] = '请选择有效的角色';
        } elseif (!$this->canAssignRole((int) $data['role_id'])) {
            $errors['role_id'] = '不能分配超出您自身权限范围的角色';
        }

        return $errors;
    }
}
