<?php

namespace App\Providers;

use App\Helper;
use App\Message;
use App\Services\UserPanel\UserPanelService;
use Hashids\Hashids;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use PayPal\Auth\OAuthTokenCredential;
use PayPal\Rest\ApiContext;

class AppServiceProvider extends ServiceProvider
{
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

        if (Helper::isDevelop()) {
            DB::listen(function ($query) {
                Helper::writeLog("sql-log", $query->sql);
                Helper::writeLog("sql-log", json_encode($query->bindings, JSON_UNESCAPED_UNICODE));
                Helper::writeLog("sql-log", $query->time);
            });
        }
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

        \Horizon::auth(function ($request) {
            return true;
        });
    }
}
