<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\UserEmployee;
use Carbon\Carbon;
use App\Helper;
use Illuminate\Http\Request;

class EmployeeLoginController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->only(['username', 'password']);

        // 解析 userId
        try {
            $decodeUserId = app('hash_id')->decode($request->input('user_id'))[0];
        } catch (\Throwable $th) {
            throw new LogicException(Helper::trans('employee-login.login.invalid-company-url'));
        }

        $credentials = array_merge($credentials, [
            'user_id' => $decodeUserId
        ]);

        if (!$token = auth('user_employee')->attempt($credentials)) {
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        return $this->respondWithToken($token);
    }

    public function me()
    {
        if (!$emplyeeToken = UserEmployee::getUserEmployeeToken()) {
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        // 返回子账户信息
        $employeeUser = \Auth::guard('user_employee')->setToken($emplyeeToken)->user()->load('user');

        return response()->json($employeeUser);
    }

    public function logout()
    {
        // 登出子账户
        if ($emplyeeToken = UserEmployee::getUserEmployeeToken()) {
            \Auth::guard('user_employee')->setToken($emplyeeToken)->logout();
        }
        auth()->logout();
        return response()->json(['message' => Helper::trans('employee.logout.success')]);
    }

    public function refresh()
    {
        // 刷新token
        if ($emplyeeToken = UserEmployee::getUserEmployeeToken()) {
            return $this->respondWithToken(\Auth::guard('user_employee')->setToken($emplyeeToken)->refresh());
        }
    }

    protected function respondWithToken($token)
    {
        $employeeUser = \Auth::guard('user_employee')->user();
        $employeeUser->updated_at = Carbon::now();
        $employeeUser->save();
        $user = $employeeUser->user;

        // 设置子账号标识
        $user->employee_token = $token; /** @phpstan-ignore-line */

        $token = \Auth::guard('web')->login($user);
        unset($user->employee_token);

        return response()->json([
            'access_token' => $token,
            'employeeUser' => $employeeUser,
            'token_type' => 'bearer',
            'expires_in' => auth()->factory()->getTTL() * 60
        ]);
    }
}
