<?php

namespace App\Providers;

use App\BulkCommodity;
use App\Commodity;
use App\Observers\BulkCommodityObserver;
use App\Observers\CommodityObserver;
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
        Commodity::observe(CommodityObserver::class);
        BulkCommodity::observe(BulkCommodityObserver::class);
    }
}
