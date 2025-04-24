<?php

namespace App\Http\Controllers\Admin;

use App\AdminRole;
use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\AdminUsersController\AssignedUsersRequest;
use App\Http\Requests\Admin\AdminUsersController\AssignUserRequest;
use App\Http\Requests\Admin\AdminUsersController\EditRequest;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminUsersController extends BaseController
{
    public function index()
    {
        $users = AdminUser::orderBy('id')->paginate(request('perPage', 20));
        return $this->response($users);
    }

    public function userManager()
    {
        $users = AdminUser::orderBy('id')->paginate(request('perPage', 20));
        return $this->response($users);
    }

    // 列出查询客户经理所属的用户
    public function assignedUsers($id, AssignedUsersRequest $request)
    {
        /** @var AdminUser $adminUser */
        $adminUser = $request->input('admin');
        $assignedUsers = User::where('admin_user_id', $adminUser->id)->paginate(request('perPage', 20));

        return $this->response(compact('assignedUsers', 'adminUser'));
    }

    public function assignUser($id, AssignUserRequest $request)
    {
        //要设置的用户
        /** @var AdminUser $admin */
        $admin = $request->input('admin');

        if ($request->input('batchAssign', false)) {
            $checkedIds = $request->input('checkedIds', null);

            if ($checkedIds) {
                $checkedIds = explode(',', $checkedIds);
                User::whereIn('id', $checkedIds)->each(function ($item) use ($id) {
                    $item->admin_user_id = $id;
                    $item->save();
                });
            } else {
                $checkedIds = [];
            }

            $uncheckedIds = array_diff($admin->assigned_users, $checkedIds);
            if (count($uncheckedIds) > 0) {
                User::whereIn('id', $uncheckedIds)->each(function ($item) {
                    $item->admin_user_id = null;
                    $item->save();
                });
            }
            return $this->response();
        }


        return $this->response($admin->assigned_users);
    }

    public function edit($id, EditRequest $request)
    {
        /** @var \App\AdminUser $user */
        $user = $request->input('admin');
//        $user = AdminUser::find($id);

        // 追加所属角色的权限参数
        $user->role->append('role_permissions');
        return $this->response($user->append('admin_user_permissions')); // 追加管理员自定义权限参数
    }

    public function create(Request $request)
    {
        $user = new AdminUser();

        $role = null;

        if ($roleName = $request->input('role')) {
            $role = AdminRole::where('name', $roleName)->first();
            $user->role_id = $role->id;
        }

        return $this->response(compact('user', 'role'));
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'username' => 'required|unique:admin_users',
            'password' => Helper::strongPasswordValidations([
                'required',
                'min:8',
                'max:32',
            ]),
            'role_id' => 'required'
        ]);

        $user = new AdminUser($request->all());
        $user->password = Hash::make($request->input('password'));
        $user->password_verify = 1;
        $user->save();
        $user->addRole($request->input('role_id'));

        return $this->response();
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name' => 'required',
            'username' => 'required',
            'role_id' => 'required',
            'password' => Helper::strongPasswordValidations([
                'min:8',
                'max:32',
            ]),
        ]);

        /**
         * @var \App\AdminUser $user
         */
        $user = AdminUser::find($id);

        if ($request->input('password')) {
            $user->password = Hash::make($request->input('password'));
            $user->password_verify = 1;
        }

        // 重新分配角色
        if ($request->input('role_id') != $user->role_id) {
            $user->deleteRole($user->role_id);
            $user->addRole($request->input('role_id'));
        }

        $user->update($request->only(['name', 'username', 'role_id', 'default_warehouse']));

        return $this->response();
    }

    public function syncPermissions(Request $request, $id)
    {
        $this->validate($request, [
            'permissions' => 'required'
        ]);

        $adminUser = AdminUser::query()->find($id);

        if (!$adminUser) {
            throw new LogicException(Helper::trans('admin.sync-permissions.user-not-exists'));
        }
        $adminUser->syncPermissions($request->input('permissions'));

        return $this->response();
    }

    public function destroy($id)
    {
        /**
         * @var \App\AdminUser $user
         */
        $user = AdminUser::find($id);
        if ($user) { /** @phpstan-ignore-line */
            $user->deleteRole($user->role_id);
            $user->deletePermissions();
            $user->delete();
        }

        return $this->response();
    }
}
