<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BatchOutboundOrder extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    // public $cacheFor = 3600 * 24 * 7;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;

    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';

    protected $appends = ['order_count', 'sku_count', 'commodity_count'];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [static::STATE_SORTING, static::STATE_SORTED];

        $defaultState = static::STATE_SORTING;

        $events = [
            [
                'name' => 'finish_sort',
                'from' => static::STATE_SORTING,
                'to' => static::STATE_SORTED,
                'before' => function () {
                    $this->orders->each(function ($order) {
                        // 从未进入已分拣状态的订单
                        if (!$order->hasSorted()) {
                            $order->runEvent('finish_sort');
                        }
                    });
                },
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function orders()
    {
        return $this->hasMany(OutboundOrder::class, 'batch_id');
    }

    public function getOrderCountAttribute()
    {
        return $this->orders->count();
    }

    public function getSkuCountAttribute()
    {
        return $this->orders->reduce(function ($carry, $order) {
            $skuCount = $order->items->count();
            return $carry + $skuCount;
        }, 0);
    }

    public function getCommodityCountAttribute()
    {
        return $this->orders->reduce(function ($carry, $order) {
            $commodityCount = $order->items->reduce(function ($itemCount, $item) {
                return $itemCount + $item->count;
            }, 0);

            return $carry + $commodityCount;
        }, 0);
    }
}
