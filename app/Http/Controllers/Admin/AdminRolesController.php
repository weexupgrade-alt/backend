<?php

namespace App\Http\Controllers\Admin;

use App\AdminRole;
use App\Http\Requests\Admin\AdminRolesController\ShowRequest;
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

    public function show($id, ShowRequest $request)
    {
        /** @var AdminRole $role */
        $role = $request->input('role');
        //删除掉已禁用的仓库权限
        $permissions = $role['permissions'];
        foreach ($permissions as $code => $item) {
            if (Warehouse::isDisableByCode($code)) {
                unset($permissions[$code]);
            }
        }
        $role['permissions'] = $permissions;

        return $this->response($role->append('role_permissions')); // 追加角色权限参数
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
