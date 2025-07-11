<?php

namespace App\Services\Business\Inventory;

use Illuminate\Support\Facades\Auth;

trait CurrentWarehouse
{
    public static function currentWarehouse()
    {
        // host有可能登录client，client不能登录host
        // host与client都有账号在线，以host的仓库归属为准
        if (Auth::guard('admin')->check()) {
            /**
             * @psalm-suppress NoInterfaceProperties
             */
            return Auth::guard('admin')->user()->default_warehouse;
        } elseif (Auth::check()) {
            /**
             * @psalm-suppress NoInterfaceProperties
             * @psalm-suppress UndefinedInterfaceMethod
             */
            // 看是否是子账号，如果是则单独设置子账号的默认仓库 #2444
            if (\Auth::guard('web')->user() && $emplyeeToken = \Auth::guard('web')->getPayload()['employee_token']) {
                /**
                 * @psalm-suppress UndefinedInterfaceMethod
                 */
                $employeeUser = \Auth::guard('user_employee')->setToken($emplyeeToken)->user();
                return $employeeUser->default_warehouse;
            } else {
                return Auth::user()->default_warehouse;
            }
        }

        return 1;
    }
}
