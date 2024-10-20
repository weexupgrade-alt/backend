<?php

namespace App\Providers;

use App\Observers\DimensionsObserver;
use App\Commodity;
use App\BulkCommodity;
use App\BulkPackingMaterial;
use App\PackingMaterial;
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
        // 监听系统内状态机的变化，状态变化之前
        'App\Events\StateMachineBeforeEvent' => [
            'App\Listeners\StateMachineBeforeListener',
            // 关于产品合并的事件监听在单独的监听器内完成
//            'App\Services\CommodityMerge\Listeners\StateBeforeListener',
        ],
        // 监听系统内状态机的变化，状态变化之后
        'App\Events\StateMachineAfterEvent' => [
            'App\Listeners\StateMachineAfterListener',
            // 关于产品合并的事件监听在单独的监听器内完成
//            'App\Services\CommodityMerge\Listeners\StateAfterListener',
            // Temu 关于出入库事件的监听
            'App\Services\Temu\Listeners\StateAfterListener',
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
    }
}
