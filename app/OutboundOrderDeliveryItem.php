<?php

namespace App;

use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property Commodity $commodity
 * @property mixed $total_mounted_count
 * @property mixed $storage_infos
 * @property OutboundOrder $order
 * @deprecated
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
//        self::observe(CommodityMergeBuCreatedObserver::class);

//        self::created(function (OutboundOrderDeliveryItem $model) {
//            //通知order重新生成冗余信息
//            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
//        });
//        self::updated(function (OutboundOrderDeliveryItem $model) {
//            //通知order重新生成冗余信息
//            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
//        });

//        self::saved(function (OutboundOrderDeliveryItem $bulkOutboundOrderDeliveryItem) {
//            $delivery = $bulkOutboundOrderDeliveryItem->delivery;
//            if ($delivery && $delivery->order) {
//                $order = $delivery->order;
//                $order->item_count = $order->getItemCount();
//                $order->save();
//            }
//        });
//        self::deleting(function (OutboundOrderDeliveryItem $model) {
//            //通知order重新生成冗余信息
//            BulkOutboundOrder::markCommoditiesUpdate($model->delivery_id);
//        });
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->order?->orderId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withTrashed();
    }


    public function getInventoryManager()
    {
        if (!$this->inventoryManager) {
            $this->inventoryManager = new Services\Inventory\Manager\BulkOutboundOrderManager($this);
        }
        return $this->inventoryManager;
    }
}
