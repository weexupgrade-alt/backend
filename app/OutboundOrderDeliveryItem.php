<?php

namespace App;

use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\OutboundOrderDeliveryItem
 *
 * @property Commodity $commodity
 * @property mixed $total_mounted_count
 * @property mixed $storage_infos
 * @property OutboundOrder $order
 * @deprecated 
 * @property int $id
 * @property int $delivery_id
 * @property int $count
 * @property int $commodity_id
 * @property string|null $new_barcode
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $lock_status
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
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
            /** @phpstan-ignore-next-line */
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
