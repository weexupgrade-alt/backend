<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\BusinessEvents\BusinessEventsInventory;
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
    /**
     * @var int 批次变动时，触发 AvaiInventoryIncreaseJob 的延迟时间，默认 60秒
     */
    public $avaiInventoryIncreaseJobDelay = 60;

    public function setAvaiInventoryIncreaseJobDelay(int $avaiInventoryIncreaseJobDelay): void
    {
        $this->avaiInventoryIncreaseJobDelay = $avaiInventoryIncreaseJobDelay;
    }


    public function tryRelease()
    {
        if ($this->mounted_count > 0) {
            return;
        }

        $this->released_at = Carbon::now();
        $this->save();
    }

    /**
     * 通过 批次可以直接查到储位
     */
    public function container()
    {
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


    public static function boot()
    {
        parent::boot();

        // 创建了新 小包箱子物品 或 大宗非转运 箱子物品，需要触发增加库存事件
        self::created(function ($model) {
            if ($model instanceof WarehousesStorageCommodity || ($model->contaiener && $model->container->is_transport === false)) {
                BusinessEventsInventory::availableIncreaseEvent(
                    $model->user_id,
                    $model->warehouse_id,
                    $model->commodity_id,
                    $model instanceof WarehousesStorageCommodity ? OutboundOrder::class : BulkOutboundOrder::class,
                    $model->avaiInventoryIncreaseJobDelay
                );
            }
        });

        self::updated(function ($batch) {
            // 小包箱子物品 或 大宗非转运 箱子物品, 如果增加库存，那么需要 触发增加库存事件
            if (
                $batch->mounted_count > $batch->getOriginal('mounted_count')
                && ($batch instanceof WarehousesStorageCommodity || ($batch->contaiener && $batch->container->is_transport === false))
            ) {
                Helper::writeLog('inventory', 'dispatch by WarehousesStorageCommodity update:' . $batch->id . '|' . $batch->commodity_id);
                BusinessEventsInventory::availableIncreaseEvent(
                    $batch->user_id,
                    $batch->warehouse_id,
                    $batch->commodity_id,
                    $batch instanceof WarehousesStorageCommodity ? OutboundOrder::class : BulkOutboundOrder::class,
                    $batch->avaiInventoryIncreaseJobDelay
                );
            }
        });
    }
}
