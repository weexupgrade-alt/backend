<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;
use Auth;
use Hash;

class AccountController extends BaseController
{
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

        // if (app('auth')->guard('user_employee')->user()) {
        //     $user = app('auth')->guard('user_employee')->user();
        // } elseif (app('auth')->user()) {
        $user = app('auth')->user();
        // }

        if (!Hash::check($oldPassword, $user->password)) {
            return $this->response([], '原密码不正确', 400);
        }

        $user->password = Hash::make($password);
        $user->save();

        return $this->response();
    }

    public function createApiToken()
    {
        $now = microtime(true);
        $user = Auth::user();

        $user_id = $user->id;

        $token = md5($now . $user_id);


        $user->api_token = $token;
        $user->save();

        return $this->response();
    }
}
