<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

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
            'oldPassword.required' => Helper::trans('account.change-password.old-password-required')
        ]);

        $oldPassword = $request->input('oldPassword');
        $password = $request->input('password');

        $user = \Auth::guard('admin')->user();

        if (!\Hash::check($oldPassword, $user->password)) {
            return $this->response([], Helper::trans('account.change-password.old-password-incorrect'), 400);
        }

        $user->password = \Hash::make($password);
        $user->password_verify = 1;
        $user->save();

        return $this->response();
    }
}
