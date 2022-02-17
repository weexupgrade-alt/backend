<?php

namespace App\Providers;

use App\DataCaches;
use App\Message;
use App\Services\DispatchService;
use App\Services\UserPanel\UserPanelService;
use Hashids\Hashids;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\ServiceProvider;
use PayPal\Auth\OAuthTokenCredential;
use PayPal\Rest\ApiContext;
use Illuminate\Support\Facades\Validator;

class AppServiceProvider extends ServiceProvider
{

    public static function appAfter() {
        DataCaches::doubleMarkAndClear();
    }
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if (!env('http')) {
            app('url')->forceScheme('https');
        }

        Validator::extend('letters', function ($attribute, $value, $parameters, $validator) {
            return preg_match('/^[a-zA-Z\pN_-_-]+$/u', $value);
        });

        \App::terminating(function () { //TODO 如果使用了swoole等，那还要看看是否每个请求都会执行terminating
            AppServiceProvider::appAfter();
        });
        \Queue::failing(function (JobFailed $event) {
            AppServiceProvider::appAfter();
        });
        \Queue::after(function () {
            AppServiceProvider::appAfter();
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        if ($this->app->environment() !== 'production') {
            $this->app->register(\Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider::class);
        }

        $this->app->singleton('hash_id', function () {
            return new Hashids(env('APP_KEY'), 10);
        });

        $this->app->singleton('paypal_api', function () {
            $api = new ApiContext(
                new OAuthTokenCredential(config('payments.paypal.client_id'), config('payments.paypal.secret'))
            );

            $api->setConfig(config('payments.paypal.config'));

            return $api;
        });

        $this->app->singleton('message_server', function () {
            return new Message();
        });

        $this->app->singleton('user_panel', function () {
            return new UserPanelService();
        });

        $this->app->singleton('dispatch_service', function () {
            return new DispatchService();
        });

        \Horizon::auth(function ($request) {
            return true;
        });
    }
}
