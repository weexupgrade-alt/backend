<?php

namespace App;

use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BatchOutboundOrder extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;

    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';

    const CACHE_FIELD_SKU_COUNT = 'cached_sku_count';
    const CACHE_FIELD_COMMODITY_COUNT = 'cached_commodity_count';
    const CACHE_FIELD_ORDER_COUNT = 'cached_order_count';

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
        return $this->hasMany(OutboundOrder::class, 'batch_id')->withTrashed();
    }

    protected $appends = ['sku_count', 'commodity_count', 'order_count'];

    public function getSkuCountAttribute()
    {
        $count = \Redis::get('batch:outboundorders:' . $this->attributes['id'] . ':skucount');
        if (empty($count)) {
            $count = \DB::select("select COALESCE(COUNT(DISTINCT(order_items.commodity_id)), 0) as count from order_items
                left join outbound_orders on order_items.orderable_id = outbound_orders.id
                left join batch_outbound_orders on outbound_orders.batch_id = batch_outbound_orders.id
                where order_items.orderable_type = 'App\OutboundOrder'
                and outbound_orders.deleted_at IS NULL
                and batch_outbound_orders.id = ?", [$this->attributes['id']]);
            $count = $count[0]->count;
            \Redis::set('batch:outboundorders:' . $this->attributes['id'] . ':skucount', $count);
        }
        return $count;
    }

    public function getCommodityCountAttribute()
    {
        $count = \Redis::get('batch:outboundorders:' . $this->attributes['id'] . ':commoditycount');
        if (empty($count)) {
            $count = \DB::select("select COALESCE(SUM(count), 0) as count from order_items
                left join outbound_orders on order_items.orderable_id = outbound_orders.id
                left join batch_outbound_orders on outbound_orders.batch_id = batch_outbound_orders.id
                where order_items.orderable_type = 'App\OutboundOrder'
                and outbound_orders.deleted_at IS NULL
                and batch_outbound_orders.id = ?", [$this->attributes['id']]);
            $count = $count[0]->count;
            \Redis::set('batch:outboundorders:' . $this->attributes['id'] . ':commoditycount', $count);
        }
        return $count;
    }

    public function getOrderCountAttribute()
    {
        $count = \Redis::get('batch:outboundorders:' . $this->attributes['id'] . ':ordercount');
        if (empty($count)) {
            $count = \DB::select("select COALESCE(COUNT(*), 0) as count from outbound_orders
                left join batch_outbound_orders on outbound_orders.batch_id = batch_outbound_orders.id
                where outbound_orders.deleted_at IS NULL
                and batch_outbound_orders.id = ?", [$this->attributes['id']]);
            $count = $count[0]->count;
            \Redis::set('batch:outboundorders:' . $this->attributes['id'] . ':ordercount', $count);
        }
        return $count;
    }
}
