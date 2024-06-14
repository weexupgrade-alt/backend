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
        return $this->belongsTo(BulkWarehouseStorage::class, 'container_id', 'container_id')->where([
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


    public static function boot()
    {
        parent::boot();
        self::saved(function (WarehousesStorageCommodity $batch) {
            $container = $batch->container;
            if ($container->maxcount < $container->getTotalMountedCountAttribute()) {
                $message = "储位：{$container->id},container_id: {$container->container_id} 库存大于最大容量,
                库存:{$container->getTotalMountedCountAttribute()}, 最大容量: {$container->maxcount}
                已阻止入库";
                Helper::writeLog('container', $message);
                Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_STORAGE]);
                throw new InventoryException("储位：{$container->container_id} 当前容量已超最大容量 ");
            }

            if ($container->total_mounted_count >= $container->maxcount) {
                $container->is_full = true;
            } else {
                $container->is_full = false;
            }
            $container->save();
        });
    }
}
