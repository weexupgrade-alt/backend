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
 * App\OutboundOrderDelivery
 *
 * @property mixed $order
 * @deprecated 
 * @property int $id
 * @property int $order_id
 * @property string|null $shipping_channel_key
 * @property string|null $warehouse_code
 * @property string|null $reference_1
 * @property string|null $reference_2
 * @property string|null $third_part_order_id
 * @property string|null $packing_slip_url
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $bill_of_landing
 * @property string|null $shipment_id
 * @property bool $is_partnered
 * @property string|null $shipment_type
 * @property int $sub_box_type
 * @property array|null $ship_from
 * @property int $custom_channel 是否自提 0=不是  1=是
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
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


}
