<?php

namespace App\Providers;

use App\Facades\RedisBridge;
use App\Services\RedisBridgeService;
use Illuminate\Support\ServiceProvider;

class RedisBridgeProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton('RedisBridge', function ($app) {
            return new RedisBridgeService();
        });
    }

    /**
     * 获取服务提供者的服务
     *
     * @return array
     */
    public function provides()
    {
        return [RedisBridge::class];
    }
}
