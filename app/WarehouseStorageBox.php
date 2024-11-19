<?php

namespace App;

use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseStorageBox extends Model implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    //protected $table = 'warehouses_storage_boxes';

    protected $fillable = [
        'container_id',
        'tracking_no',
        'boxId',
    ];

    public static function appendOrderProps($boxes)
    {
        foreach ($boxes as $_stBox) {
            $_stBox->occupiedByOrder();
        }
    }

    public function tryRelease(): void
    {
        if ($this->items()->sum('mounted_count') > 0) {
            return;
        }
        // 大宗在释放箱子时，不再软删箱子物品 https://github.com/zipto/backend-app/issues/2861
        // $this->items()->delete();
        // 释放箱子时，检查储位上是否有转运标记以及是否装满
        $container = $this->container;
        if ($container->is_transport && $container->is_full) {
            $container->is_full = false;
            $container->save();
        }
        $this->delete();
    }

    public function items()
    {
        return $this->hasMany(WarehouseStorageBoxCommodity::class, 'box_id');
    }

    /**
     * $container
     * @return BelongsTo
     */
    public function container()
    {
        return $this->belongsTo(WarehouseStorage::class, 'container_id');
    }

    public function entryBox()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'tracking_no', 'trackingNumber');
    }

    public function boxMap()
    {
        return $this->hasMany(InboundOrderWarehouseStorageBoxMap::class, 'bulk_storage_box_id');
    }


    public function getUserIdAttribute()
    {

        return $this->container->currentHistory()->user_id;
    }

    // 根据特殊格式的tracking（bulk_warehouse_entry-BA810842011100001）查找大宗入库单
    // 根据特殊格式的tracking（warehouse-entry-A810842011100001）查找大宗入库单
    public function entry()
    {
        if (starts_with($this->tracking_no, 'bulk_warehouse_entry')) {
            $entryList = explode('-', $this->tracking_no);
            $entryId = $entryList[1];

            if (starts_with($entryId, WarehouseEntry::orderIdPrefix())) {
                return WarehouseEntry::where('entryId', $entryId)->first();
            }
        } elseif (starts_with($this->tracking_no, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY)) {
            $entryList = explode('-', $this->tracking_no);
            $entryId = array_pop($entryList);

            if (starts_with($entryId, WarehouseEntry::orderIdPrefix())) {
                return WarehouseEntry::where('entryId', $entryId)->first();
            }
        }

        return null;
    }

    public function occupiedByOrder()
    {
        $this->occupiedByOrder = null;
        foreach ($this->chainedEntryBoxes() as $_entryBox) {
            if (
                !is_null($_entryBox->order_id)
                && !$_entryBox->order->isState(OutboundOrder::STATE_FINISHED)
            ) {
                $_entryBox->order->makeHidden(['deliveries']); // 阻止循环调用
                $this->occupiedByOrder = $_entryBox->order->id;
            }
        }
        return $this->occupiedByOrder;
    }

    /**
     * 弃用关联的转运头程箱子
     */
    public function disableChainedEntryBoxes()
    {
        foreach ($this->chainedEntryBoxes() as $_entryBox) {
            $entry = $_entryBox->entry;
            if ($entry->is_transport && $entry->is_truck) {
                $_entryBox->disable();
            } elseif ($entry->is_transport) {
                $_entryBox->disable();
            }
        }
    }

    /**
     * 找出关联的转运头程箱子（如果有的话）
     * @return array
     */
    public function chainedEntryBoxes()
    {
        $chainedEntryBoxes = [];
        foreach ($this->boxMap as $_map) {
            $entryBox = $_map->entryBox;
            if (!empty($entryBox->entry) && $entryBox->entry->is_transport) {
                $chainedEntryBoxes[] = $entryBox;
            }
        }
        return $chainedEntryBoxes;
    }

    public static function boot()
    {
        parent::boot();
        // 注册观察者，处理创建数据的时候 添加 data_type 的值
        self::observe(CreateDataTypeObserver::class);
    }

    protected static function booted(): void
    {
        //static::addGlobalScope(new DataTypeScope());
    }
}
