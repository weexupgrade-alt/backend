<?php

namespace App;

use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\Inventory\StockTakeManager\StockTakeManager;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property string $lock_status
 * @property \App\Commodity|\App\BulkCommodity $commodity
 */
class OrderItem extends Model implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;

    /**
     * SKU 的库存状态：超过储位上限/有货|无货|等待补货
     */
    public const SKU_CONTAINER_INSUFFINCIENCY = 'container_insufficiency';
    public const SKU_SUFFINCIENCY = 'sufficiency';
    public const SKU_INSUFFINCIENCY = 'insufficiency';
    public const SKU_WAIT_SUPPLY = 'wait_supply';

    private $inventoryManager = null;

    protected $fillable = ['commodity_id', 'count', 'lock_status'];

    protected $casts = [
        'meta' => 'json',
    ];

    protected $appends = [
        'stocktake',
    ];

    public function getStocktakeAttribute()
    {
        return WarehouseEntriesStocktake::query()
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_ORDER)
            ->where('source_id', $this->id)
            ->first();
    }

    public function orderable()
    {
        return $this->morphTo();
    }

    // 关联清点表
    public function stockTake()
    {
        return $this->hasOne(WarehouseEntriesStocktake::class, 'source_id', 'id')
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_ORDER);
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


    public function backlogs()
    {
        return WarehousesStorageCommoditiesBacklog::where([
            'source_id' => $this->orderable_id,
            'commodity_id' => $this->commodity_id,
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
        ])->get();
    }

    public function backlogConfirmed()
    {
        return WarehousesStorageCommoditiesBacklog::where([
            'source_id' => $this->orderable_id,
            'commodity_id' => $this->commodity_id,
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM,
        ])->get();
    }

    public function getLabelContainers()
    {
        $backlogs = $this->backlogs();
        $containers = [];
        foreach ($backlogs as $backlog) {
            $containers[$backlog['warehouses_storages_id']] = $backlog->container->storage_area . '-' . $backlog->container->container_id;
        }
        return implode(',', $containers);
    }


    public static function boot()
    {
        parent::boot();

        self::saved(
            function (OrderItem $model) {
                $order = $model->getOrder();
                if (!$order) {
                    return ;
                }
                // 也可能是退货单，所以必须是出库单才能触发
                if (! ($order instanceof OutboundOrder)) {
                    return ;
                }
                $order->item_count = $order->getItemCount();
                $order->save();
            }
        );
    }
}
