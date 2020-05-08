<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\OrderItem
 *
 * @property int $id
 * @property int $count
 * @property int $orderable_id
 * @property string $orderable_type
 * @property int $commodity_id
 * @property string|null $state
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Commodity $commodity
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $orderable
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereOrderableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereOrderableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\OrderItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class OrderItem extends Model implements Auditable
{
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

    public static function getOnlyOneSKUSmallOutBoundOrders(
        $fromTimeStr,
        $commodityIds
    ) {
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

        if (
            $order &&
            ($order->isState(OutboundOrder::STATE_SORTING) ||
                $order->isState(OutboundOrder::STATE_SORTED) ||
                $order->isState(OutboundOrder::STATE_UNCHARGED))
        ) {
            $orderSortingCount = $this->count;
        } else {
            $orderSortingCount = 0;
        }

        return $orderSortingCount;
    }

    public function otherSortingCount()
    {
        $order = $this->orderable;

        // 总占用数量
        $totalSortingCount = $this->commodity->sortingCountByWarehouse(
            $order->warehouse_id
        );

        // 其它订单占用数 = 总占用数 - 本订单占用数
        return $totalSortingCount - $this->orderSortingCount();
    }

    public function isSufficiency()
    {
        $order = $this->orderable;

        // 商品库存数量
        $totalCount = $this->commodity->totalCountByWarehouse(
            $order->warehouse_id
        );
        $otherSortingCount = $this->otherSortingCount();

        $availableCount = $totalCount - $otherSortingCount;

        if ($this->count <= $availableCount) {
            return true;
        }

        return false;
    }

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
            InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER => new Services\Inventory\Manager\OutboundOrderManager(
                $this
            ),
        ];
    }
}
