<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class AccountController extends Controller
{
    public function changePassword(Request $request)
    {
        $this->validate($request, [
            'oldPassword' => 'required',
            'password' => Helper::strongPasswordValidations([
                'required',
                'min:8',
                'max:32',
                'confirmed'
            ]),
        ], [
            'oldPassword.required' => '旧密码字段必须填写'
        ]);

        $oldPassword = $request->input('oldPassword');
        $password = $request->input('password');

        $user = \Auth::guard('admin')->user();

        if (!\Hash::check($oldPassword, $user->password)) {
            return $this->response([], '原密码不正确', 400);
        }

        $user->password = \Hash::make($password);
        $user->password_verify = 1;
        $user->save();

        return $this->response();
    }
}
