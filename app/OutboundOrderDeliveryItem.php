<?php

namespace App;

use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property OutboundOrderDelivery $delivery
 * @property Commodity $commodity
 * @property mixed $total_mounted_count
 * @property mixed $storage_infos
 */
class OutboundOrderDeliveryItem extends CommonOrderItem implements Auditable
{
    use HasSnowflakePrimary;
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;


    private $inventoryManager = null;

    protected $fillable = ['commodity_id', 'new_barcode', 'count'];

    protected $appends = [
        'declareEnglishName',
        'declareChineseName',
        'SKU',
        'declareValue',
        'weight',
        'key',
    ];

    public static function boot()
    {
        parent::boot();

        // 进行创建时，查看准备创建的业务内是否存在准备合并的产品
        self::observe(CommodityMergeBuCreatedObserver::class);

        self::created(function (OutboundOrderDeliveryItem $model) {
            //通知order重新生成冗余信息
            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
        });
        self::updated(function (OutboundOrderDeliveryItem $model) {
            //通知order重新生成冗余信息
            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
        });

        self::saved(function (OutboundOrderDeliveryItem $bulkOutboundOrderDeliveryItem) {
            $delivery = $bulkOutboundOrderDeliveryItem->delivery;
            if ($delivery && $delivery->order){
                $order = $delivery->order;
                $order->item_count = $order->getItemCount();
                $order->save();
            }
        });
        self::deleting(function (OutboundOrderDeliveryItem $model) {
            //通知order重新生成冗余信息
            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
        });
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withTrashed();
    }

    public function delivery()
    {
        return $this->belongsTo(OutboundOrderDelivery::class);
    }

    public function storageItems()
    {
        return $this->hasMany(WarehouseStorageBoxCommodity::class, 'commodity_id', 'commodity_id');
    }

    public function getKeyAttribute()
    {
        return $this->commodity_id;
    }

    public function getDeclareEnglishNameAttribute()
    {
        return $this->commodity->declareEnglishName;
    }

    public function getDeclareChineseNameAttribute()
    {
        return $this->commodity->declareChineseName;
    }

    public function getDeclareValueAttribute()
    {
        return $this->commodity->declareValue;
    }

    public function getWeightAttribute()
    {
        return $this->commodity->weight;
    }

    public function getHeightAttribute()
    {
        return $this->commodity->height;
    }

    public function getWidthAttribute()
    {
        return $this->commodity->width;
    }

    public function getLengthAttribute()
    {
        return $this->commodity->length;
    }

    public function getSKUAttribute()
    {
        return $this->commodity->SKU;
    }

    public function getBarcodeAttribute()
    {
        return $this->commodity->barCode;
    }

    public function getInventoryManager()
    {
        if (!$this->inventoryManager) {
            $this->inventoryManager = new Services\Inventory\Manager\BulkOutboundOrderManager($this);
        }
        return $this->inventoryManager;
    }

    public function newBarcodes()
    {
        return $this->hasMany(OutboundOrderDeliveryItemNewBarcode::class, 'item_id', 'id');
    }
}
