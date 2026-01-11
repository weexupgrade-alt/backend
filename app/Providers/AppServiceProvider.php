<?php

namespace App\Providers;

use App;
use App\DataCaches;
use App\Helper;
use App\Message;
use App\Services\External\Robot\RobotService;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use App\Services\Global\SingletonPool\SingletonPoolService;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\UserPanel\UserPanelService;
use Hashids\Hashids;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use PayPal\Api\Payment;
use PayPal\Auth\OAuthTokenCredential;
use PayPal\Rest\ApiContext;
use Imagick;
use URL;

class AppServiceProvider extends ServiceProvider
{
    public static function appBusinessStart()
    {
        DataCaches::clear();
        app(SingletonPoolService::class)->init();
    }

    public static function appBusinessEnd()
    {
        try {
            DataCaches::doubleMarkAndClear();
        } catch (\Exception $e) {
            App\Services\Business\Notify\NotifyServer::sendError(Helper::exceptionMsg($e), [App\Services\Internal\Notify\Feishu::TAG_SYSTEM], App\Services\Internal\Notify\Feishu::LEVEL_ERROR, false);
        }

        try {
            app(SingletonPoolService::class)->clear();
        } catch (\Exception $e) {
            App\Services\Business\Notify\NotifyServer::sendError(Helper::exceptionMsg($e), [App\Services\Internal\Notify\Feishu::TAG_SYSTEM], App\Services\Internal\Notify\Feishu::LEVEL_ERROR, false);
        }
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        URL::forceRootUrl(config('app.url'));

        if (!env('http')) {
            app('url')->forceScheme('https');
        }

        Validator::extend('letters', function ($attribute, $value, $parameters, $validator) {
            return preg_match('/^[a-zA-Z\pN_-_-]+$/u', $value);
        });


        \App::terminating(function () {
            //TODO 如果使用了swoole等，那还要看看是否每个请求都会执行terminating,不行就改其它方式
            AppServiceProvider::appBusinessEnd();
            app('AliLog')->sendBatch();
        });
        \Queue::before(function () {
            AppServiceProvider::appBusinessStart();
        });
        \Queue::failing(function (JobFailed $event) {
            App\Queues\JobFailed::queueFailing($event);
            AppServiceProvider::appBusinessEnd();
            app('AliLog')->sendBatch();
        });
        \Queue::after(function () {
            AppServiceProvider::appBusinessEnd();
            app('AliLog')->sendBatch();
        });

        /**
         * 框架的 input 方法获取参数时，如果参数为 null，是不会走到默认值的逻辑；
         * 这里扩展一个 inputValueEmptyDefault 方法，当参数为 null 或者空字符串时，返回默认值
        */
        Request::macro('inputValueEmptyDefault', function ($key, $default = null) {
            /**
             * @psalm-suppress UndefinedMethod
             * @phpstan-ignore-next-line
             */
            $value = $this->input($key, $default);
            return (is_null($value) || empty($value)) ? $default : $value;
        });

        register_shutdown_function([app('AliLog'), 'sendBatch']);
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

        $this->app->singleton('robotService', function () {
            return new RobotService();
        });

        $this->app->singleton(Imagick::class, function () {
            return new Imagick();
        });

        $this->app->singleton(SnowflakeService::class, function () {
            return new SnowflakeService();
        });

        $this->app->singleton(SingletonPoolService::class, function () {
            $s = new SingletonPoolService();
            /*** @psalm-suppress UndefinedPropertyAssignment */
            $s->isConstructedAsSingleton = true;
            return $s;
        });

        $this->app->singleton(TimeRangeFilter::class, function () {
            return new TimeRangeFilter();
        });

        \Event::listen('Illuminate\Console\Events\CommandStarting', function ($event) {
            Helper::WriteLog('artisan_command', json_encode($event));
            if (!\Illuminate\Support\Facades\App::environment("testing")) {
                try {
                    $command = $event->command;
                    if (is_null($command)) {
                        return;
                    }
                    // 先检查 Redis 是否可用
                    Redis::connection()->ping();
                    Redis::rpush(Helper::REDIS_KEY_PREFIX . "artisan:{$command}:start_times", microtime(true));
                } catch (\Exception $e) {
                    Helper::writeLog('artisan_stats', $e->getMessage());
                }
            }
        });

        \Event::listen('Illuminate\Console\Events\CommandFinished', function ($event) {
            Helper::WriteLog('artisan_command', 'Finished: ' . $event->command . ' | ExitCode=' . $event->exitCode);
            if (!\Illuminate\Support\Facades\App::environment("testing")) {
                try {
                    $command = $event->command;
                    if (is_null($command)) {
                        return;
                    }
                    Redis::connection()->ping();
                // 从对应列表中取出开始时间，计算本次执行时长
                    $startTime = Redis::lpop(Helper::REDIS_KEY_PREFIX . "artisan:{$command}:start_times");
                    Helper::artisanCommandLog($command, $startTime);
                } catch (\Exception $e) {
                    Helper::WriteLog('artisan_command', 'Error: ' . $e->getMessage());
                }
            }
        });

        \Horizon::auth(function ($request) {
            return true;
        });

        $this->app->singleton('AliLog', function () {
            return new App\Services\External\Ali\AliLog();
        });

        $this->app->singleton(App\Services\Global\RequestCache::class, function () {
            return new App\Services\Global\RequestCache();
        });

        $this->app->singleton('PaypalPayment', function () {
            return new Payment();
        });

        // Paypal 回调时，需要用到，提前绑定到容器中
        $this->app->singleton('PaypalPaymentFromPaymentId', function ($app, array $parameters) {
            if (count($parameters) !== 2) {
                throw new \InvalidArgumentException('PaypalPaymentFromPaymentId needs 2 parameters');
            }
            list($paymentId, $apiContext) = $parameters;
            return Payment::get($paymentId, $apiContext);
        });

        $this->app->singleton(App\Observers\UserDisableObserver::class, function () {
            return new App\Observers\UserDisableObserver();
        });

        $this->app->singleton(App\Services\Internal\Sender\SenderService::class, function () {
            return new App\Services\Internal\Sender\SenderService();
        });

        $this->app->singleton(App\Services\Internal\DataCompass\DataCompassService::class, function () {
            return new App\Services\Internal\DataCompass\DataCompassService();
        });
    }
}
