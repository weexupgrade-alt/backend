<?php

namespace App;

use App\Models\BulkOutboundOrderDeliveryItemNewBarcode;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property BulkOutboundOrderDelivery $delivery
 * @property Commodity $commodity
 * @property mixed $total_mounted_count
 * @property mixed $storage_infos
 */
class BulkOutboundOrderDeliveryItem extends CommonOrderItem implements Auditable
{
    use HasSnowflakePrimary;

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

        self::created(function (BulkOutboundOrderDeliveryItem $model) {
            //通知order重新生成冗余信息
            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
        });
        self::updated(function (BulkOutboundOrderDeliveryItem $model) {
            //通知order重新生成冗余信息
            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
        });

        self::saved(function (BulkOutboundOrderDeliveryItem $bulkOutboundOrderDeliveryItem) {
            $delivery = $bulkOutboundOrderDeliveryItem->delivery;
            if ($delivery && $delivery->order){
                $order = $delivery->order;
                $order->item_count = $order->getItemCount();
                $order->save();
            }
        });
        self::deleting(function (BulkOutboundOrderDeliveryItem $model) {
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
        return $this->belongsTo(BulkOutboundOrderDelivery::class);
    }

    public function storageItems()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'commodity_id', 'commodity_id');
    }

    public function getKeyAttribute()
    {
        return $this->commodity_id;
    }

    public function getDeclareEnglishNameAttribute()
    {
        return $this->commodity ? $this->commodity->declareEnglishName : 'not found';
    }

    public function getDeclareChineseNameAttribute()
    {
        return $this->commodity ? $this->commodity->declareChineseName : 'not found';
    }

    public function getDeclareValueAttribute()
    {

        return $this->commodity ? $this->commodity->declareValue : '0';
    }

    public function getWeightAttribute()
    {
        return $this->commodity ? $this->commodity->weight : 0;
    }

    public function getHeightAttribute()
    {
        return $this->commodity ? $this->commodity->height : 0;
    }

    public function getWidthAttribute()
    {
        return $this->commodity ? $this->commodity->width : 0;
    }

    public function getLengthAttribute()
    {
        return $this->commodity ? $this->commodity->length : 0;
    }

    public function getSKUAttribute()
    {
        return $this->commodity ? $this->commodity->SKU : 'not found';
    }

    public function getBarcodeAttribute()
    {
        return $this->commodity ? $this->commodity->barCode : 'not found';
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
        return $this->hasMany(BulkOutboundOrderDeliveryItemNewBarcode::class, 'item_id', 'id');
    }
}
