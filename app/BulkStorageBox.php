<?php

namespace App;

use App\Services\Charge\Manager\BulkStorageBoxItemManager;
use App\Services\Charge\Manager\BulkStorageBoxManager;
use App\Services\UserPanel\UserPanelService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkStorageBox extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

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

    public function items()
    {
        return $this->hasMany(BulkStorageBoxItem::class, 'box_id');
    }

    public function container()
    {
        return $this->belongsTo(BulkWarehouseStorage::class, 'container_id');
    }

    public function entryBox()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'tracking_no', 'trackingNumber');
    }

    public function boxMap()
    {
        return $this->hasMany(BulkStorageBoxMap::class, 'bulk_storage_box_id');
    }


    public function getUserIdAttribute()
    {

        return $this->container->currentHistory->user_id;
    }

    // 根据特殊格式的tracking（bulk_warehouse_entry-BA810842011100001）查找大宗入库单
    public function entry()
    {
        if (starts_with($this->tracking_no, 'bulk_warehouse_entry')) {
            $entryList = explode(BulkWarehouseBox::joinKey(), $this->tracking_no);
            $entryId = $entryList[1];

            if (starts_with($entryId, BulkWarehouseEntry::orderIdPrefix())) {
                return BulkWarehouseEntry::where('entryId', $entryId)->first();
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
                && !$_entryBox->order->isState(BulkOutboundOrder::STATE_FINISHED)
            ) {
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
                //TODO 卡车转运批次暂时不处理
            } else if ($entry->is_transport) {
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

    public function tryRelease()
    {
        if ($this->items()->sum('mounted_count') > 0) {
            return;
        }

        $this->dumpOut();
    }

    public function dumpOut()
    {
        $this->items()->delete();
        $this->delete();
    }


    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new BulkStorageBoxManager($this);
        }

        return $this->chargeManager;
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function getStorageChargeDiscount($path, $isTransport = false)
    {
        $name = $isTransport ? UserPanelService::NAME_TRANSPORT_STORAGE : UserPanelService::NAME_STORAGE;
        $discount =  $this->container->currentHistory->user->getDiscount(
            $this->container->warehouse_id,
            $name,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_BY_CARGO,
            $path
        );

        return $discount;
    }

}
