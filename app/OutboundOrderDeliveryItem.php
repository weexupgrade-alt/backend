<?php

namespace App;

use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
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
            if ($delivery && $delivery->order) {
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

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->delivery?->order?->orderId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withTrashed();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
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
