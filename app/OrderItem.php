<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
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
 * @property-read \App\Commodity|null $commodity
 * @property-read Model|\Eloquent $orderable
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereOrderableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereOrderableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OrderItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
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

    public function orderSortingCount()
    {
        $order = $this->orderable;

        if ($order && true === $order->isStockSufficiency()) {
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
