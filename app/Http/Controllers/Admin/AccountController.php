<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class AccountController extends Controller
{
    public function getChangePassword()
    {
        return view('admin.account.change-password');
    }

    public function changePassword(Request $request)
    {
        $this->validate($request, [
            'oldPassword' => 'required',
            'password' => 'required|min:6|confirmed',
        ], [
            'oldPassword.required' => '旧密码字段必须填写'
        ]);

        $oldPassword = $request->input('oldPassword');
        $password = $request->input('password');

        $user = \Auth::guard('admin')->user();

        if (!\Hash::check($oldPassword, $user->password)) {
            return back()->with(['message' => '原密码不正确', 'alert-class' => 'danger']);
        }

        $user->password = \Hash::make($password);
        $user->save();

        return back()->with(['message' => '修改成功']);
    }
}
