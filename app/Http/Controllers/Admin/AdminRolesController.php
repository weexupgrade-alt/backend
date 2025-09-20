<?php

namespace App\Http\Controllers\Admin;

use App\AdminRole;
use App\AdminRoleMenu;
use App\Http\Requests\Admin\AdminRolesController\ShowRequest;
use App\Models\Acl\AdminPermission;
use Illuminate\Http\Request;

class AdminRolesController extends BaseController
{
    public function index()
    {
        $roles = AdminRole::orderBy('id')->paginate(request('perPage', 50));
        return $this->response($roles);
    }

    public function show($id, ShowRequest $request)
    {
        /** @var AdminRole $role */
        $role = $request->input('role');
        $role->append('role_permissions');
        $role->menu_list = config('admin_menus');
        $role->append('warehouse_menu_keys');

        return $this->response($role); // 追加角色权限参数
    }

    public function create()
    {
        /** @phpstan-ignore-next-line */
        return $this->response(['permission_list' => AdminPermission::query()->get()->makeHidden([
            'id',
            'parent_id',
            'created_at',
            'updated_at',
            'deleted_at',
        ])->toTree()]);
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required|unique:admin_roles'
        ]);

        $role = new AdminRole($request->only(['name']));
        $role->save();
        $role->syncPermissions($request->input('role_permissions', []));

        return $this->response();
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name' => 'required',
            'role_permissions' => 'array',
            'warehouse_menu_keys' => 'array',
        ]);

        $role = AdminRole::find($id);
        $role->update($request->only(['name']));
        $role->syncPermissions($request->input('role_permissions', []));
        $role->syncWarehouseMenuKeys($request->input('warehouse_menu_keys', []));

        return $this->response();
    }

    public function destroy($id)
    {
        /** @var AdminRole $role */
        $role = AdminRole::find($id);
        if ($role) { /** @phpstan-ignore-line */
            $role->deletePermissions();
            AdminRoleMenu::query()->where('admin_role_id', $role->id)->delete();
            $role->delete();
        }

        return $this->response();
    }
}
