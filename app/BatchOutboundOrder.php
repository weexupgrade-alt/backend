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

    const CACHE_FIELD_ORDER_ITEMS_COUNT = 'cached_order_items_count';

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

    /*public static function markOrderItemsCountUpdate($orderId) {
        //要做一个单例池，根据orderId获取batchId
        DataCaches::markForUpdate(static::class, $batchId, static::CACHE_FIELD_ORDER_ITEMS_COUNT);
    }*/

    public function makeCachedOrderItemsCount($appendFields=false, $forceRefresh = false) {
        $field = static::CACHE_FIELD_ORDER_ITEMS_COUNT;
        list($dataCache, $flag) = DataCaches::getRefreshFlag(static::class, $this->id, $field);
        if (false !== $flag || $forceRefresh) {
            $dataCache->updateCache($field, $this->countOrderItems(), false);
        }
        $this->{$field} = $dataCache->getCache($field);

        if($appendFields) {
            $this->order_count = $this->{$field}['order_count'];
            $this->sku_count = $this->{$field}['sku_count'];
            $this->commodity_count = $this->{$field}['commodity_count'];
        }
    }

    public function countOrderItems() {
        $orderCount = 0;
        $commodityCount = 0;
        $commodityList = [];
        $orders = OutboundOrder::query()
            ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
            ->setEagerLoads([])
            ->where('batch_id', $this->id)
            ->get();
        foreach($orders as $order) {
            $order->setAppends([]);
            foreach($order->items as $item) {
                if(!isset($commodityList[$item->commodity_id])) {
                    $commodityList[$item->commodity_id] = true;
                }
                $commodityCount += $item->count;
            }
            $orderCount ++;
        }
        $skuCount = count($commodityList);
        return [
            'order_count'=>$orderCount,
            'sku_count'=>$skuCount,
            'commodity_count'=>$commodityCount
        ];
    }
}
