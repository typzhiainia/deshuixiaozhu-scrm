<?php

namespace App\Controllers;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Support\Acl;
use App\Support\Database;
use App\Support\Validator;

/**
 * 角色与权限管理
 */
class RoleController extends Controller
{
    public function index(): void
    {
        Acl::authorize('role.manage');

        $this->view('roles.index', [
            'title'       => '角色权限',
            'roles'       => Role::allWithStats(),
            'permissions' => Acl::permissionGroups(),
            'errors'      => take_errors(),
            'userCounts'  => [],
        ]);
    }

    public function store(): void
    {
        Acl::authorize('role.manage');

        $data = [
            'name'        => (string) input('name', ''),
            'code'        => strtolower((string) input('code', '')),
            'description' => (string) input('description', ''),
        ];

        $validator = Validator::make($data)
            ->required('name', '角色名称')
            ->length('name', '角色名称', 1, 30)
            ->required('code', '角色标识')
            ->username('code', '角色标识');

        if ($validator->fails()) {
            $this->redirectWithErrors('/roles', $validator->errors(), $data);
        }
        if (Database::one('SELECT id FROM roles WHERE code = ?', [$data['code']])) {
            $this->redirectWithErrors('/roles', ['code' => '角色标识已存在'], $data);
        }

        $permissions = array_values(array_intersect(
            array_map('strval', (array) ($_POST['permissions'] ?? [])),
            array_keys(Acl::allPermissions())
        ));
        if (!$this->canGrantPermissions($permissions)) {
            $this->redirectWithErrors('/roles', ['permissions' => '不能授予超出您自身权限范围的权限'], $data);
        }

        $roleId = Role::insert([
            'name'        => $data['name'],
            'code'        => $data['code'],
            'description' => $data['description'] !== '' ? $data['description'] : null,
            'permissions' => json_encode($permissions, JSON_UNESCAPED_UNICODE),
            'is_system'   => 0,
        ]);

        ActivityLog::operation('角色管理', '新增角色', '新增角色 ' . $data['name'], 'role', $roleId);
        flash('success', '角色创建成功');
        redirect('/roles');
    }

    public function update(string $id): void
    {
        Acl::authorize('role.manage');

        $roleId = (int) $id;
        $role = Role::find($roleId);
        if (!$role) {
            abort(404, '角色不存在。');
        }

        $currentPermissions = Role::permissionsOf($role);
        $isSuperRole = in_array('*', $currentPermissions, true);
        if (!$this->canGrantPermissions($currentPermissions)) {
            abort(403, '不能修改超出自身权限范围的角色。');
        }
        $name = (string) input('name', $role['name']);
        $description = (string) input('description', '');

        $permissions = array_values(array_intersect(
            array_map('strval', (array) ($_POST['permissions'] ?? [])),
            array_keys(Acl::allPermissions())
        ));

        // 超级管理员角色保持全权限，避免误操作导致系统失去管理员
        if ($isSuperRole) {
            $permissions = ['*'];
        } elseif (!$this->canGrantPermissions($permissions)) {
            abort(403, '不能授予超出您自身权限范围的权限。');
        }

        Role::updateById($roleId, [
            'name'        => $name !== '' ? $name : $role['name'],
            'description' => $description !== '' ? $description : null,
        ]);
        Role::savePermissions($roleId, $permissions);

        ActivityLog::operation('角色管理', '编辑角色', '编辑角色 ' . $role['name'] . '，权限数 ' . count($permissions), 'role', $roleId);
        flash('success', '角色权限已保存');
        redirect('/roles');
    }

    public function destroy(string $id): void
    {
        Acl::authorize('role.manage');

        $roleId = (int) $id;
        $role = Role::find($roleId);
        if (!$role) {
            abort(404, '角色不存在。');
        }
        if (!$this->canGrantPermissions(Role::permissionsOf($role))) {
            abort(403, '不能删除超出自身权限范围的角色。');
        }
        if ((int) $role['is_system'] === 1) {
            flash('error', '内置角色不允许删除');
            redirect('/roles');
        }
        if (Role::userCount($roleId) > 0) {
            flash('error', '该角色下仍有员工，无法删除');
            redirect('/roles');
        }

        Role::deleteById($roleId);
        ActivityLog::operation('角色管理', '删除角色', '删除角色 ' . $role['name'], 'role', $roleId);
        flash('success', '角色已删除');
        redirect('/roles');
    }

    /**
     * 非超级管理员只能授予 / 维护自己拥有的权限，防止通过角色管理越权提权
     *
     * @param array<int,string> $permissions
     */
    private function canGrantPermissions(array $permissions): bool
    {
        if (Acl::isSuperAdmin()) {
            return true;
        }
        foreach ($permissions as $permission) {
            if ($permission === '*' || !Acl::can((string) $permission)) {
                return false;
            }
        }
        return true;
    }
}
