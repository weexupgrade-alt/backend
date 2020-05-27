<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Setting;
use App\User;
use App\AdminRole;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Hash;

class AdminUsersController extends BaseController
{
    public function index()
    {
        $users = AdminUser::orderBy('id')->paginate(50);
        return $this->response($users);
    }

    public function userManager()
    {
        $users = AdminUser::orderBy('id')->paginate(50);
        return $this->response($users);
    }

    // 列出查询客户经理所属的用户
    public function assignedUsers($id)
    {
        $adminUser = AdminUser::find($id);
        $assignedUsers = User::where('admin_user_id', $adminUser->id)->paginate(50);

        return $this->response(compact('assignedUsers', 'adminUser'));
    }

    public function assignUser($id, Request $request)
    {
        $username = $request->input('username');
        $userId = $request->input('userId');
        $phone = $request->input('phone');
        $state = $request->input('state');

        $batchAssign = $request->input('batchAssign', false);

        //要设置的用户
        $admin = AdminUser::find($id);
        $usersQuery = User::canAssignUser($id)->orderBy('id', 'desc');

        if ($batchAssign) {
            $checkedIds = $request->input('checkedIds', null);
            $uncheckedIds = $request->input('unckeckedIds', null);

            if ($checkedIds) {
                $checkedIds = explode(',', $checkedIds);
                User::whereIn('id', $checkedIds)->update([
                    'admin_user_id' => $id
                ]);
            }

            if ($uncheckedIds) {
                $uncheckedIds = explode(',', $uncheckedIds);
                User::whereIn('id', $uncheckedIds)->update([
                    'admin_user_id' => null
                ]);
            }

            return $this->response();
        }

        if ($username) {
            $usersQuery = $usersQuery->where('username', 'like', '%' . $username . '%');
        }

        if ($phone) {
            $usersQuery = $usersQuery->where('phone', 'like', '%' . $phone . '%');
        }

        if ($userId) {
            $usersQuery = $usersQuery->where('id', $userId);
        }

        $users = $usersQuery->paginate(30);

        return $this->response(compact('admin', 'users', 'username', 'userId', 'phone', 'state'));
    }

    public function edit($id)
    {
        $user = AdminUser::find($id);

        return $this->response($user);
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
            'password' => 'required',
            'role_id' => 'required'
        ]);

        $user = new AdminUser($request->all());
        $user->password = Hash::make($request->input('password'));
        $user->save();

        return $this->response();
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name' => 'required',
            'username' => 'required',
            'role_id' => 'required'
        ]);

        $user = AdminUser::find($id);

        if ($request->input('password')) {
            $user->password = Hash::make($request->input('password'));
        }

        $user->update($request->only(['name', 'username', 'role_id', 'default_warehouse']));

        return $this->response();
    }

    public function destroy($id)
    {
        $user = AdminUser::find($id);
        $user->delete();
        
        return $this->response();
    }
}
