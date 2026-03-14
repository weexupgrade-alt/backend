<?php

namespace App\Http;

use App\Http\Middleware\RequestMiddleware;
use App\Http\Middleware\SequinGlobalCacheMiddleware;
use App\Http\Middleware\SwitchGetReadDatabaseMiddleware;
use App\Http\Middleware\ValidateSourceMiddleware;
use App\Http\Middleware\WarehouseMiddleware;
use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array
     */
    protected $middleware = [
        \App\Http\Middleware\SetLocaleMiddleware::class,
        RequestMiddleware::class,
        // \Fruitcake\Cors\HandleCors::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \Illuminate\Foundation\Http\Middleware\CheckForMaintenanceMode::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        WarehouseMiddleware::class,
    ];

    /**
     * The priority-sorted list of middleware.
     *
     * Forces non-global middleware to always be in the given order.
     *
     * @var string[]
     */
    protected $middlewarePriority = [
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        \Illuminate\Session\Middleware\AuthenticateSession::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
        \App\Http\Middleware\AssignGuardMiddleware::class,
        \Tymon\JWTAuth\Http\Middleware\Authenticate::class,
        ValidateSourceMiddleware::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            // \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\DimensionsMiddleware::class,
            ValidateSourceMiddleware::class,
            SwitchGetReadDatabaseMiddleware::class,
            SequinGlobalCacheMiddleware::class,
        ],

        'api' => [
            'api.token',
            'throttle:1000,1',
            'bindings',
            SwitchGetReadDatabaseMiddleware::class,
        ],

        'temu' => [
            'temu.token',
            'temu.sign',
            'temu.save.origin',
            SwitchGetReadDatabaseMiddleware::class,
        ],

        'sf' => [
            'sf.sign',
            'sf.xml.request',
            'sf.save.origin',
            'sf.xml.response',
        ],

    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array
     */
    protected $routeMiddleware = [
        'auth' => \Tymon\JWTAuth\Http\Middleware\Authenticate::class,
        'auth.guard' => \App\Http\Middleware\AssignGuardMiddleware::class,
        'api.token' => \App\Http\Middleware\ApiTokenMiddleware::class,
        'bindings' => \Illuminate\Routing\Middleware\SubstituteBindings::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        // 'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'throttle' => \App\Http\Middleware\ThrottleMiddleware::class,
        'admin' => \App\Http\Middleware\AdminMiddleware::class,
        'home' => \App\Http\Middleware\HomeMiddleware::class,
        'robot.api.token' => \App\Http\Middleware\ApiForRobotTokenMiddleware::class,
        'feature_filter' => \App\Http\Middleware\FeatureFilterMiddleware::class,
        'auth.basic' => \App\Http\Middleware\BasicAuthMiddleware::class,
        'temu.token' => \App\Http\Middleware\TemuTokenMiddleware::class,
        'check.token' => \App\Http\Middleware\CheckTokenMiddleware::class,
        'temu.sign' => \App\Http\Middleware\TemuSignMiddleware::class,
        'temu.save.origin' => \App\Http\Middleware\TemuSaveOriginMiddleWare::class,
        'sf.xml.request' => \App\Http\Middleware\SfExpress\SfXmlRequestMiddleware::class,
        'sf.sign' => \App\Http\Middleware\SfExpress\SfSignMiddleware::class,
        'sf.save.origin' => \App\Http\Middleware\SfExpress\SfSaveOriginMiddleWare::class,
        'sf.xml.response' => \App\Http\Middleware\SfExpress\SfXmlResponseMiddleware::class,
        'common.api.validate.source' => \App\Http\Middleware\CommonApiValidateSource::class,
        'userpanel.api' => \App\Http\Middleware\UserPanelMiddleware::class,
        'async.api' => \App\Http\Middleware\AsyncMiddleware::class,
    ];
}
