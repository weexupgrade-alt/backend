<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Lock\SimpleRoughLock;
use Illuminate\Database\Eloquent\Collection;

/**
 * 储位类
 * 因为当前大宗储位 和 小包储位 模型并未合并
 * 但有一些方法是共用的，所以这里抽象出一个父类
 * 避免需要在各自的类里面去实现，造成代码冗余
 */
class Storage extends AppModel
{
    public function getTotalMountedCountAttribute()
    {
        return $this->storageCommodity()->sum('mounted_count');
    }

    /**
     * 获得当前储位，有多少库存未被锁定
     */
    public function countFree()
    {
        return $this->getTotalMountedCountAttribute() - $this->countLocked();
    }

    /**
     * 获得当前储位，有多少库存被下架方案锁定了
     * @return int
     */
    public function countLocked()
    {
        // 拿到所有批次
        $batches = $this->storageCommodity()
            ->where('mounted_count', '>', 0)
            ->get();
        $lockedCount = 0;
        // 依次统计每个批次的锁定数量
        foreach ($batches as $batch) {
            $lockedCount += $batch->backlogsDraft()->sum('count');
        }
        return $lockedCount;
    }


    /**
     * 统计当前仓库，待下架的数量
     */
    public function updateLockCount()
    {
        $this->lock_count = $this->backlogs()->sum('count');
        $this->save();
    }

    /**
     * @whj-notice
     * 大宗储位3.0， 一个储位只会对应1个箱子，1箱子对应1产品
     * 那么从储位这里就能拿到商品的所有批次，和小包的：  WarehousesStorage::storageCommodity() 一样
     * 最终到模型合并时，这2个方法，也能一起合并
     */
    public function storageCommodity()
    {
        return $this->hasMany($this->isBulk() ? BulkStorageBoxItem::class : WarehousesStorageCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->where('storage_area', $this->storage_area)
            ->orderBy("put_on_at", "asc");
    }

    public function backlogs()
    {
        return $this->hasMany(WarehousesStorageCommoditiesBacklog::class, 'warehouses_storages_id')
            ->where('commodity_id', $this->commodity_id)
            ->where('status', WarehousesStorageCommoditiesBacklog::STATUS_DRAFT);
    }


    public function isBulk()
    {
        return $this instanceof BulkWarehouseStorage;
    }
}
