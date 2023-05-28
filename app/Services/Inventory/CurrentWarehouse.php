<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\Auth;

trait CurrentWarehouse
{
    public static function currentWarehouse()
    {
        // host有可能登录client，client不能登录host
        // host与client都有账号在线，以host的仓库归属为准
        if (Auth::guard('admin')->check()) {
            return Auth::guard('admin')->user()->default_warehouse;
        } elseif (Auth::check()) {
            return Auth::user()->default_warehouse;
        }

        return 1;
    }
}
