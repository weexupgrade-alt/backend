<?php

namespace App;

use App\Models\WarehouseStorageCommodityBacklog;

/**
 * 储位类
 * 因为当前大宗储位 和 小包储位 模型并未合并
 * 但有一些方法是共用的，所以这里抽象出一个父类
 * 避免需要在各自的类里面去实现，造成代码冗余
 *
 * @property int $lock_count
 * @property int $warehouse_id
 * @property string $storage_area
 * @property int|null $commodity_id
 * @property-read \Illuminate\Database\Eloquent\Collection|WarehouseStorageCommodityBacklog[] $backlogs
 * @property-read int|null $backlogs_count
 * @property-read mixed $total_mounted_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageBoxCommodity[] $storageCommodity
 * @property-read int|null $storage_commodity_count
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


    public function storageCommodity()
    {
        return $this->hasMany(WarehouseStorageBoxCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->where('storage_area', $this->storage_area)
            ->orderBy("put_on_at", "asc");
    }

    public function backlogs()
    {
        return $this->hasMany(WarehouseStorageCommodityBacklog::class, 'warehouses_storages_id')
            ->where('commodity_id', $this->commodity_id)
            ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT);
    }
}
