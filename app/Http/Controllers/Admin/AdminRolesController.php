<?php

namespace App\Http\Controllers\Admin;

use App\AdminRole;
use App\Warehouse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class AdminRolesController extends BaseController
{
    public function index()
    {
        $roles = AdminRole::orderBy('id')->paginate(request('perPage', 20));
        return $this->response($roles);
    }

    public function show($id)
    {
        $role = AdminRole::find($id);
        //删除掉已禁用的仓库权限
        $permissions = $role['permissions'];
        foreach ($permissions as $code => $item) {
            if (Warehouse::isDisableByCode($code)) {
                unset($permissions[$code]);
            }
        }
        $role['permissions'] = $permissions;

        $rolePermissions = $role['role_permissions'];
        foreach ($rolePermissions as $warehouseId => $item) {
            if (
                Warehouse::isDisableByCode(Warehouse::find($warehouseId)->code)
            ) {
                unset($rolePermissions[$warehouseId]);
            }
        }

        return $this->response($role);
    }

    public function create()
    {
        return $this->response(['permission_list' => config('admin_permissions')]);
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required|unique:admin_roles',
            'permissions' => 'required'
        ]);

        $role = new AdminRole($request->only(['name', 'permissions']));
        $role->save();
        $role->syncPermissions($request->input('role_permissions', []));

        return $this->response();
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name' => 'required',
            'permissions' => 'required'
        ]);

        $role = AdminRole::find($id);
        $role->update($request->only(['name', 'permissions']));
        $role->syncPermissions($request->input('role_permissions', []));

        return $this->response();
    }

    public function destroy($id)
    {
        $role = AdminRole::find($id);
        if ($role) {
            $role->deletePermissions();
            $role->delete();
        }

        return $this->response();
    }
}
