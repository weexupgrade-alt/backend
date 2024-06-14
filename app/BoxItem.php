<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * 大宗批次 BulkStorageBoxItem 模型 和 小包批次模型 WarehousesStorageCommodity
 * 有很多逻辑类似，集中到这里，避免代码重复，也为了后续真正合并做准备
 * @property int $mounted_count
 * @property Carbon|null $released_at
 * @property Carbon|null $put_on_at
 * @property int $warehouse_id
 * @property string $storage_area
 * @property int $container_id
 * @property int $id
 * @property int $commodity_id
 * @property int $count
 * @property BulkWarehouseStorage|WarehousesStorage $container
 */
class BoxItem extends Model
{
    public function tryRelease()
    {
        if ($this->mounted_count > 0) {
            return;
        }

        $this->released_at = Carbon::now();
        $this->save();
    }

    /**
     * @whj-notice 储位3.0之后，将能直接通过批次就能找到储位，所以这里不需要通过箱子找到储位
     * 另外，这个函数从返回一个 储位对象 改为 返回 关联(RelationShip)
     * 是为了和 小包批次 WarehousesStorageCommodity::container 函数保持一致， 以便于后续合并
     * 这样改动，可能会造成一些异常，应当在储位3.0改造中逐一修复
     */
    public function container()
    {
//                if (!$this->box || !$this->box->container) {
//                    return null;
//                }
//                return $this->box->container;
        $storageClass = $this instanceof WarehousesStorageCommodity ? WarehousesStorage::class : BulkWarehouseStorage::class;
        return $this->belongsTo($storageClass, 'container_id', 'container_id')->where([
            'warehouse_id' => $this->warehouse_id,
            'storage_area' => $this->storage_area
        ]);
    }


    /**
     * 计算库龄（已经上架了多少天，向上取整， 满 24 小时算一天，不足一天算一天 ）
     * 如果不传时间，就按照当前时间来计算
     */
    public function putOnDays($current_time = null)
    {
        if ($this->put_on_at == null) {
            throw  new LogicException("没有上架时间");
        }
        if (!$current_time) {
            $current_time = Carbon::now();
        }
        $seconds = Carbon::parse($this->put_on_at)->diffInSeconds($current_time, true);
        return ceil($seconds / 86400);
    }


    public function backlogsDraft()
    {
        return $this->hasMany(WarehousesStorageCommoditiesBacklog::class, 'batch_id')
            ->where('status', WarehousesStorageCommoditiesBacklog::STATUS_DRAFT);
    }
}
