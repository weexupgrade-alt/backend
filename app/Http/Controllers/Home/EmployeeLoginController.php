<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\User;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;

class EmployeeLoginController extends Controller
{
    use AuthenticatesUsers;
    protected $redirectTo = '/home';

    public function __construct()
    {
        $this->middleware('guest');
    }

    public function loginForm($account_id)
    {
        try {
            $id = app('hash_id')->decode($account_id)[0];
        } catch (\ErrorException $e) {
            throw new LogicException('无效企业地址');
        }

        $user = User::find($id);

        if (is_null($user)) {
            throw new LogicException('无效企业地址');
        }

        return view('auth.ram-login', [
            'login_url' => route('ram-login', ['account_id' => $account_id]),
            'account_id' => $account_id,
            'user' => $user
        ]);
    }

    public function username()
    {
        return 'username';
    }

    protected function guard()
    {
        return \Auth::guard('user_employee');
    }

    protected function validateLogin(Request $request)
    {
        $this->validate($request, [
            $this->username() => 'required',
            'password' => 'required',
            'user_id' => 'required',
        ]);
    }

    protected function credentials(Request $request)
    {
        $data = $request->only($this->username(), 'password');
        return array_merge($data, [
            'user_id' => app('hash_id')->decode($request->input('user_id'))[0]
        ]);
    }

    protected function authenticated(Request $request, $userEmployee)
    {
        $user = $userEmployee->user;
        \Auth::guard('web')->login($user);
    }
}
