<?php

namespace App;

use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property string|null $bulk_print_state
 * @property string|null $batchable_type
 * @property string|null $label_url
 * @property string|null $bulk_print_error
 * @property Collection|null $orders
 */
class BatchOutboundOrder extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    public const STATE_SORTING = 'sorting';
    public const STATE_SORTED = 'sorted';

    public const BULK_PRINT_ERR = 'bulk_print_err'; //大宗批量打印失败
    public const BULK_PRINT_SUCCESS = 'bulk_print_success'; //大宗批量打印成功
    public const BULK_PRINTING = 'bulk_printing'; //大宗批量打印中


    public const CACHE_FIELD_ORDER_ITEMS_COUNT = 'cached_order_items_count';

    protected $appends = [
        'show_state',
    ];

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

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function orders()
    {
        if ($this->batchable_type == OutboundOrder::class) {
            return $this->hasMany(OutboundOrder::class, 'batch_id')->withTrashed();
        } else {
            return $this->hasMany(BulkOutboundOrder::class, 'batch_id')->withTrashed();
        }
    }

    public function getShowStateAttribute()
    {
        return $this->state;
    }

    /*public static function markOrderItemsCountUpdate($orderId) {
        //要做一个单例池，根据orderId获取batchId
        DataCaches::markForUpdate(static::class, $batchId, static::CACHE_FIELD_ORDER_ITEMS_COUNT);
    }*/

    //从缓存中读取批次的三个数据：订单数、sku数、商品数；如果检查到缓存需要更新，则更新后再读取
    public function makeCachedOrderItemsCount($appendFields = false, $forceRefresh = false)
    {
        $field = static::CACHE_FIELD_ORDER_ITEMS_COUNT;
        //获取关联的dataCache实例用来存取缓存，以及缓存是否需要更新的flag。如果flag不为false，则需要更新缓存。
        list($dataCache, $flag) = DataCaches::getRefreshFlag(static::class, $this->id, $field);
        if (false !== $flag || $forceRefresh) {
            //更新缓存
            $dataCache->updateCache($field, $this->countOrderItems(), false);
        }
        //读取最新的缓存
        $this->{$field} = $dataCache->getCache($field);

        //根据业务需要的其它逻辑
        if ($appendFields) {
            $this->order_count = $this->{$field}['order_count'];
            $this->sku_count = $this->{$field}['sku_count'];
            $this->commodity_count = $this->{$field}['commodity_count'];
            if (isset($this->{$field}['pac_ss_count'])) {
                $this->pac_ss_count = $this->{$field}['pac_ss_count'];
            }
        }
    }

    //实时计算批次的三个数据：订单数、sku数、商品数
    public function countOrderItems()
    {
        $orderCount = 0;
        $commodityCount = 0;
        $commodityList = [];
        // 如果小包分拣批次中包含PAC_SS订单，则该批次隐藏打印标签按钮
        // https://github.com/zipto/backend-app/issues/1933
        $pacSSCount = 0;
        if ($this->batchable_type == OutboundOrder::class) {
            $query = OutboundOrder::query();
        } else {
            $query = BulkOutboundOrder::query();
        }
        $orders = $query
            ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
            ->setEagerLoads([])
            ->where('batch_id', $this->id)
            ->get();
        foreach ($orders as $order) {
            if ($this->batchable_type == OutboundOrder::class) {
                if ($order->shipping_channel_key == 'PAC_SS') {
                    $pacSSCount++;
                }
            }
            $order->setAppends([]);
            foreach ($order->items as $item) {
                if (!isset($commodityList[$item->commodity_id])) {
                    $commodityList[$item->commodity_id] = true;
                }
                $commodityCount += $item->count;
            }
            $orderCount++;
        }
        $skuCount = count($commodityList);
        return [
            'order_count' => $orderCount,
            'sku_count' => $skuCount,
            'commodity_count' => $commodityCount,
            'pac_ss_count' => $pacSSCount,
        ];
    }


    /**
     * 大宗批量打印成功时的回调
     */
    public function bulkPrintSuccess($label)
    {
        $this->bulk_print_state = static::BULK_PRINT_SUCCESS;
        $this->label_url = $label;
        $this->save();
    }

    /**
     * 大宗批量打印失败时的回调
     * @param $msg 失败时候的信息：比如xxx订单的 第x个箱子打印失败
     */
    public function bulkPrintError($msg)
    {
        DB::transaction(function () use ($msg) {
            $this->orders->each(function ($order) {
                $order->runEvent('cancel_sort');
            });
            $this->bulk_print_state = static::BULK_PRINT_ERR;
            $this->bulk_print_error = $msg;
            $this->save();
            $this->delete();
        });
    }
}
