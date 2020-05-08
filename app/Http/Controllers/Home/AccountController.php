<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;
use Auth;
use Hash;

class AccountController extends BaseController
{
    public function getChangePassword()
    {
        return view('home.account.change-password');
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

        $user = null;

        if (app('auth')->guard('user_employee')->user()) {
            $user = app('auth')->guard('user_employee')->user();
        } elseif (app('auth')->user()) {
            $user = app('auth')->user();
        }

        if (!Hash::check($oldPassword, $user->password)) {
            return back()->with(['message' => '原密码不正确', 'alert-class' => 'danger']);
        }

        $user->password = Hash::make($password);
        $user->save();

        return back()->with(['message' => '修改成功']);
    }

    public function createApiToken()
    {
        $now = microtime(true);
        $user = Auth::user();

        $user_id = $user->id;

        $token = md5($now . $user_id);


        $user->api_token = $token;
        $user->save();

        return back()->with('message', '生成成功');
    }
}
