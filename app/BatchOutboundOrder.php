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
}
