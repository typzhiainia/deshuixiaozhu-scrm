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

        $isSuperRole = in_array('*', Role::permissionsOf($role), true);
        $name = (string) input('name', $role['name']);
        $description = (string) input('description', '');

        $permissions = array_values(array_intersect(
            array_map('strval', (array) ($_POST['permissions'] ?? [])),
            array_keys(Acl::allPermissions())
        ));

        // 超级管理员角色保持全权限，避免误操作导致系统失去管理员
        if ($isSuperRole) {
            $permissions = ['*'];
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
}
