<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

abstract class WarehouseStorageArea extends Model
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    public static $rawConfig;

    /**
     * 上架商品
     *
     * @param $commodityId integer
     * @param $count integer
     * @param $changeMethod string 上架的渠道
     * @return mixed
     */
    abstract public static function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null);

    protected static function rawConfig()
    {
        return config('warehouse.storage_areas.' . self::$rawConfig);
    }

    public function getCommodity()
    {
        return Commodity::query()->withoutGlobalScope(
            \App\Scopes\DataAccessScope::class
        )->find($this->commodity_id);
    }

    // 库存增减后，WarehouseStorageArea对象里的commodity没有更新，因此要重新查询
    public function totalQuantity()
    {
        return $this->getCommodity()->totalCountByWarehouse($this->warehouse_id);
    }

    public function addCount($count, $changeMethod, $remark = null)
    {

        if ($count == 0) {
            return;
        }

        \DB::transaction(function () use ($count, $changeMethod, $remark) {
            // 密集区或流通区库存变化

            $beforeQuantity = $this->storageCommidty->sum('count') ?? 0;
            $afterQuantity = $beforeQuantity + $count;

            // 总库存 = 密集区+流通区 库存变化

            $totalQuantity = $this->totalQuantity() + $count;

            $log = new InventoryLog([
                'storage_area' => static::$rawConfig,
                'changeMethod' => $changeMethod,
                'beforeQuantity' => $beforeQuantity,
                'afterQuantity' => $afterQuantity,
                'addQuantity' => $count,
                'deduceQuantity' => 0,
                'containerId' => $this->container_id,
                'commodityId' => $this->commodity_id,
                'user_id' => $this->getCommodity()->user_id,
                'warehouse_id' => $this->warehouse_id,
                'remark' => $remark,
                'total_quantity' => $totalQuantity
            ]);

            $log->save();

            //产品上架 记录储位 数量 上架时间
            WarehousesStorageCommodity::create([
                'container_id' => $this->container_id,
                'count' => $count,
                'put_on_at' => Carbon::now(),
            ]);
        });
    }

    public function deduceCount($count, $changeMethod, $remark = null)
    {
        if ($count == 0) {
            return;
        }

        \DB::transaction(function () use ($count, $changeMethod, $remark) {
            $beforeQuantity = $this->count ?? 0;
            $afterQuantity = $beforeQuantity - $count;
            $totalQuantity = $this->totalQuantity() - $count;

            $log = new InventoryLog([
                'storage_area' => static::$rawConfig,
                'changeMethod' => $changeMethod,
                'beforeQuantity' => $beforeQuantity,
                'afterQuantity' => $afterQuantity,
                'addQuantity' => 0,
                'deduceQuantity' => $count,
                'containerId' => $this->container_id,
                'commodityId' => $this->commodity_id,
                'user_id' => $this->commodity->user_id,
                'warehouse_id' => $this->warehouse_id,
                'remark' => $remark,
                'total_quantity' => $totalQuantity
            ]);

            $log->save();

            $this->count = $log->afterQuantity;
            $this->save();
        });
    }

    public function setCount($count, $changeMethod, $remark = null)
    {
        $oldCount = $this->count;

        if ($count > $oldCount) {
            $this->addCount($count - $oldCount, $changeMethod);
        } else {
            $this->deduceCount($oldCount - $count, $changeMethod);
        }
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.warehouse-storages.full-access", $currentWarehouse);
    }

    public static function boot()
    {
        parent::boot();
    }
}
