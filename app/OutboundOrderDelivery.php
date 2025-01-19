<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\Services\Logistics\Carrier;
use App\Services\Logistics\Ups;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @deprecated
 */
class OutboundOrderDelivery extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public $current_order;

    protected $shipping_channel;

    public const TYPE_SHIPPING_CHANNEL_UPS = 'UPS_GRD';
    public const TYPE_SHIPPING_CHANNEL_FEDEX = 'FedEx_GRD';
    public const TYPE_SHIPPING_CHANNEL_FEDEX_LARGE = 'FedEx_GRD_LARGE';
    public const TYPE_SHIPPING_CHANNEL_TRUCK = 'truck';

    protected $fillable = [
        'shipping_channel_key',
        'warehouse_code',
        'reference_1',
        'reference_2',
        'packing_slip_url',
        'bill_of_landing',
        'third_part_order_id',
        'ship_from',
        'order_id',
        'sub_box_type',
        'remark',
        'custom_channel',
    ];

    protected $casts = [
        'ship_from' => 'json',
        'meta' => 'json',
    ];

    protected $hidden = ['current_order'];

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->order?->orderId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    /**
     * 获取拥有的发货单明细
     * HasMany<BulkOutboundOrderDeliveryItem>
     */
//    public function items(): HasMany
//    {
//        return $this->hasMany(OutboundOrderDeliveryItem::class, 'delivery_id');
//    }

    /**
     * @return HasMany
     */
//    public function boxes()
//    {
//        return $this->hasMany(OutboundOrderDeliveryBox::class, 'delivery_id')->orderBy('id');
//    }

    /**
     * 获取所属的订单
     * BelongsTo<BulkOutboundOrder>
     */
//    public function order(): BelongsTo
//    {
//        return $this->belongsTo(BulkOutboundOrder::class, 'order_id')
//            ->withoutGlobalScope(OutboundOrderTypeScope::class);
//    }


}
