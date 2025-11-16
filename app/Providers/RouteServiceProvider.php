<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * This namespace is applied to your controller routes.
     *
     * In addition, it is set as the URL generator's root namespace.
     *
     * @var string
     */
    protected $namespace = 'App\Http\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        //

        parent::boot();
    }

    /**
     * Define the routes for the application.
     *
     * @return void
     */
    public function map()
    {
        $this->mapApiRoutes();

        $this->mapWebRoutes();

        $this->mapBulkRoute();

        $this->mapOrderRoute();

        $this->mapReturnPlanRoute();

        $this->mapTruckRoute();

        $this->mapRobotRoute();

        $this->mapApiForRobotRoutes();

        $this->mapMobileRoute();

        $this->mapTemuRoute();

        $this->mapTemuInnerRoute();

        $this->mapHybridPickingRoute();

        $this->mapTiktokRoute();

        $this->mapTiktokInnerRoute();

        $this->mapCheckRoute();

        $this->mapSfRoute();
    }

    protected function mapBulkRoute()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/bulk.php'));
    }

    protected function mapOrderRoute()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/order.php'));
    }

    protected function mapReturnPlanRoute()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/return.php'));
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     *
     * @return void
     */
    protected function mapWebRoutes()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/web.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     *
     * @return void
     */
    protected function mapApiRoutes()
    {
        Route::prefix('api')
            ->middleware('api')
            ->group(base_path('routes/api.php'));
    }

    protected function mapTruckRoute()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/truck.php'));
    }

    protected function mapRobotRoute()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/robot.php'));
    }
    /**
     * Define the "api/robot" routes for the application.
     *
     * These routes are typically stateless.
     *
     * @return void
     */
    protected function mapApiForRobotRoutes()
    {
        Route::prefix('api/robot')
            ->group(base_path('routes/apiForRobot.php'));
    }
    protected function mapMobileRoute()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/mobile.php'));
    }

    protected function mapTemuRoute()
    {
        Route::prefix('api/temu/')
            ->namespace($this->namespace)
            ->group(base_path('routes/temu.php'));
    }

    protected function mapTemuInnerRoute()
    {
        Route::prefix('temu/')
            ->namespace($this->namespace)
            ->group(base_path('routes/temuInner.php'));
    }

    protected function mapHybridPickingRoute()
    {
        Route::middleware('web')
            ->namespace($this->namespace)
            ->group(base_path('routes/hybridPicking.php'));
    }

    protected function mapTiktokRoute()
    {
        Route::prefix('api/tiktok/')
            ->namespace($this->namespace)
            ->group(base_path('routes/tiktok.php'));
    }

    protected function mapTiktokInnerRoute()
    {
        Route::prefix('tiktok/')
            ->namespace($this->namespace)
            ->group(base_path('routes/tiktokInner.php'));
    }

    protected function mapCheckRoute()
    {
        Route::prefix('api/check')
            ->namespace($this->namespace)
            ->group(base_path('routes/check.php'));
    }

    protected function mapSfRoute()
    {
        Route::prefix('api/sf/')
            ->namespace($this->namespace)
            ->group(base_path('routes/sfExpress.php'));
    }
}
