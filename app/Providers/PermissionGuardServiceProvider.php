<?php

namespace App\Providers;

use App\Services\Business\HomePermissionGuard;
use Illuminate\Support\ServiceProvider;

class PermissionGuardServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the application services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Register the application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton('permission_guard', function ($app) {
            // 检查是否是子账号登陆
            // 如果是子账号登陆 传入UserEmployee进入权限检查
            // 如果不是子账号 传入User
            $authUser = null;

            // if ($app['auth']->guard('user_employee')->user()) {
            //     $authUser = $app['auth']->guard('user_employee')->user();
            // } elseif ($app['auth']->user()) {
            $authUser = $app['auth']->user();
            // }

            return new HomePermissionGuard($authUser);
        });

        $this->app->singleton('admin_permission_guard', function ($app) {
            $authUser = $app['auth']->guard('admin')->user();

            return new HomePermissionGuard($authUser);
        });
    }
}
