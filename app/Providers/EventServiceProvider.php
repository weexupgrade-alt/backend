<?php

namespace App\Providers;


use App\Observers\DimensionsObserver;

use App\Commodity;
use App\BulkCommodity;
use App\BulkPackingMaterial;
use App\PackingMaterial;
use App\OutboundOrder;
use App\ReturnOrder;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        'Illuminate\Database\Events\QueryExecuted' => [
            'App\Listeners\DbQueryListener',
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        
        parent::boot();
        //注册尺寸观察者
        Commodity::observe(DimensionsObserver::class);
        BulkCommodity::observe(DimensionsObserver::class);
        PackingMaterial::observe(DimensionsObserver::class);
        BulkPackingMaterial::observe(DimensionsObserver::class);
        OutboundOrder::observe(DimensionsObserver::class);
        //ReturnOrder::observe(DimensionsObserver::class);
    }
}
