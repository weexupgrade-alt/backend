<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

abstract class WarehouseStorageArea extends Model
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    public function getCommodity()
    {
        return Commodity::query()->withoutGlobalScope(
            \App\Scopes\DataAccessScope::class
        )->find($this->commodity_id);
    }

    public function addCount($count, $changeMethod, $remark = null, $putOnAt = null)
    {
        if ($count == 0) {
            return;
        }

        \DB::transaction(function () use ($putOnAt, $count, $changeMethod, $remark) {
            $userId = $this->getCommodity()->user_id;

            $beforeQuantity = WarehousesStorage::currentTotalCount($this->container_id, $this->warehouse_id);
            $afterQuantity = $beforeQuantity + $count;

            //产品上架 记录储位 数量 上架时间
            $storageCommodity = WarehousesStorageCommodity::create([
                'container_id' => $this->container_id,
                'mounted_count' => $count,
                'put_on_at' => $putOnAt == null ? Carbon::now() : $putOnAt,
                'warehouse_id' => $this->warehouse_id,
                'source' => $changeMethod,
                'count' => $count,
                'mounted_count' => $count,
                'commodity_id' => $this->commodity_id,
                'user_id' => $userId
            ]);

            $log = new InventoryLog([
                'storage_area' => $storageCommodity->id,
                'changeMethod' => $changeMethod,
                'beforeQuantity' => $beforeQuantity,
                'afterQuantity' => $afterQuantity,
                'addQuantity' => $count,
                'deduceQuantity' => 0,
                'containerId' => $this->container_id,
                'commodityId' => $this->commodity_id,
                'user_id' => $userId,
                'warehouse_id' => $this->warehouse_id,
                'remark' => $remark,
                'total_quantity' => $afterQuantity
            ]);

            $log->save();
        });
    }

    public function deduceCount($count, $changeMethod, $remark = null)
    {
        if ($count == 0) {
            return;
        }

        \DB::transaction(function () use ($count, $changeMethod, $remark) {
            $userId = $this->getCommodity()->user_id;

            // 遵循先进先出的原则 根据出库总数查找出库批次，一次扣除库存
            $storageCommodity = WarehousesStorageCommodity::query()
                ->where([
                    'container_id' => $this->container_id,
                    'warehouse_id' => $this->warehouse_id
                ])
                ->where('count', '>', 0)
                ->orderBy('put_on_at', 'asc')
                ->first();

            // 当前批次库存
            $storageCommodityCount = $storageCommodity->mounted_count;
            // 本次实际扣减数量；
            $deduceCount = $count > $storageCommodityCount ? $storageCommodityCount : $count;
            // 当前批次减去出库数量
            $storageCommodity->mounted_count = $storageCommodityCount - $deduceCount;

            // 储位下所有库存
            $beforeQuantity = WarehousesStorage::currentTotalCount($this->container_id, $this->warehouse_id);
            // 储位下所有库存减去出库数量
            $afterQuantity = $beforeQuantity - $deduceCount;

            // 如果库存为0，则释放当前库存位置
            if ($storageCommodity->mounted_count == 0) {
                $storageCommodity->released_at = Carbon::now();
            }
            $storageCommodity->save();

            $log = new InventoryLog([
                'storage_area' => $storageCommodity->id,
                'changeMethod' => $changeMethod,
                'beforeQuantity' => $beforeQuantity,
                'afterQuantity' => $afterQuantity,
                'addQuantity' => 0,
                'deduceQuantity' => $deduceCount,
                'containerId' => $this->container_id,
                'commodityId' => $this->commodity_id,
                'user_id' => $userId,
                'warehouse_id' => $this->warehouse_id,
                'remark' => $remark,
                'total_quantity' => $afterQuantity
            ]);
            $log->save();

            //是否有剩余 如果有则继续寻找下一批次
            $leftCount = $count - $storageCommodityCount > 0 ? $count - $storageCommodityCount : 0;

            if ($leftCount > 0) {
                return $this->deduceCount($leftCount, $changeMethod, $remark);
            }

            $log = "小包出库， {$remark}, 出库商品: {$this->getCommodity()->SKU},  出库数量 : {$count},  出库时间: {$log->created_at->format('Y-m-d H:i:s')}, 出库位置: {$log->containerId} : {$log->storage_area}, 上架时间: {$storageCommodity->put_on_at}";
            Helper::writeLog('charge-20-test-log', $log);

            $this->tryRelease();
        });
    }

    public function setCount($count, $changeMethod, $remark = null)
    {
        $oldCount = $this->mounted_count;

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
