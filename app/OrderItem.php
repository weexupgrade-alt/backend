<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class OrderItem extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;

    private $inventoryManager = null;

    protected $fillable = ['commodity_id', 'count'];

    protected $casts = [
        'meta' => 'json',
    ];

    public function orderable()
    {
        return $this->morphTo();
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public function getOrder()
    {
        $order = $this->orderable;

        if (!$order && $this->orderable_type == OutboundOrder::class) {
            $order = OutboundOrder::onlyTrashed()->find($this->orderable_id);
        }

        return $order;
    }

    public static function getOnlyOneSKUSmallOutBoundOrders($fromTimeStr, $commodityIds)
    {
        return self::query()
            ->where("orderable_type", "=", "App\OutboundOrder")
            ->where('count', 1)
            ->whereIn("commodity_id", $commodityIds)
            ->groupBy("orderable_id")
            ->orderBy('orderable_id', 'desc')
            ->havingRaw("count(1) = 1")
            ->selectRaw("orderable_id,max(commodity_id) as commodity_id")
            ->whereExists(function ($query) use ($fromTimeStr) {
                $query
                    ->selectRaw("1")
                    ->from("outbound_orders")
                    ->where("updated_at", ">", $fromTimeStr)
                    ->whereNotNull("outbound_orders.actual_weight")
                    ->whereRaw("order_items.orderable_id = outbound_orders.id");
            })
            ->limit(10)
            ->get();
    }

    public function orderSortingCount()
    {
        $order = $this->orderable;

        if ($order && ($order->isState(OutboundOrder::STATE_SORTING) ||
            $order->isState(OutboundOrder::STATE_SORTED) ||
            $order->isState(OutboundOrder::STATE_UNCHARGED))) {
            $orderSortingCount = $this->count;
        } else {
            $orderSortingCount = 0;
        }

        return $orderSortingCount;
    }

    public function otherSortingCount()
    {
        $order = $this->getOrder();

        // 总占用数量
        $totalSortingCount = $this->commodity->sortingCountByWarehouse($order->warehouse_id);

        // 其它订单占用数 = 总占用数 - 本订单占用数
        $otherSortingCount = $totalSortingCount - $this->orderSortingCount();
        if ($otherSortingCount < 0) {
            return 0;
        }

        return $otherSortingCount;
    }

    // 库存充足
    public function isSufficiency()
    {
        $order = $this->getOrder();

        // 商品库存数量
        $totalCount = $this->commodity->totalCountByWarehouse($order->warehouse_id);
        $otherSortingCount = $this->otherSortingCount();

        $availableCount = $totalCount - $otherSortingCount;

        Helper::WriteLog('zipto_charging', "[" . static::class . $this->id . "] " . json_encode(['totalCount' => $totalCount, 'otherSortingCount' => $otherSortingCount, 'needCount' => $this->count]));
        if ($this->count <= $availableCount) {
            Helper::WriteLog('zipto_charging', "[" . static::class . $this->id . "] isSufficiency...");
            return true;
        }

        return false;
    }

    // 库存缺少
    public function insufficiency()
    {
        return !$this->isSufficiency();
    }

    public function getInventoryManager($type)
    {
        if (!$this->inventoryManager) {
            $this->inventoryManager = $this->inventoryTypesMap()[$type];
        }
        return $this->inventoryManager;
    }

    protected function inventoryTypesMap()
    {
        return [
            InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER => new Services\Inventory\Manager\OutboundOrderManager($this),
        ];
    }
}
