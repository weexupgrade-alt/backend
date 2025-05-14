<?php

namespace App\Models\Tiktok;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\Traits\HasSnowflakePrimary;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\Tiktok\TkOriginalOrder
 *
 * @property int    $id
 * @property int    $tk_pull_order_log_id                   TK拉取订单日志 ID
 * @property int    $third_party_shop_info_id               第三方店铺信息 ID
 * @property string $tk_order_id                            TK订单 ID
 * @property int    $user_id                                至美通用户 ID
 * @property int    $tk_warehouse_id                        TK仓库 ID
 * @property string $warehouse_code                         至美通仓库编码
 * @property string $fulfillment_type                       履约类型: FULFILLMENT_BY_SELLER|FULFILLMENT_BY_TIKTOK|DILAYANI_TOKOPEDIA
 * @property string $shipping_type                          运输类型: TIKTOK 卖家从抖音获取运单标签|SELLER 卖家自行发货
 * @property string $split_or_combine_tag                   指示订单是拆分还是合并: COMBINED|SPLIT
 * @property string $status                                 订单状态: UNPAID|ON_HOLD|AWAITING_SHIPMENT|PARTIALLY_SHIPPING|AWAITING_COLLECTION|IN_TRANSIT|DELIVERED|COMPLETED|CANCELLED
 * @property string $state                                  订单处理状态
 * @property string $abnormal_reason                        异常原因
 * @property int    $abnormal_code                          异常code
 * @property array  $recipient_address                      收货地址详情对象
 * @property array  $packages                               packages 数组
 * @property array  $line_items                             订单条目详情数组
 * @property int    $shipping_provider_id                   当前货运提供商的 ID
 * @property string $shipping_provider                      当前货运提供商名称
 * @property string $create_time                            订单创建时间
 * @property string $update_time                            订单更新时间
 * @property int    $buyer_user_id                          买家用户 ID
 * @property string $tracking_number                        货运单号 (包裹发货后可用)
 * @property string $buyer_message                          买家备注
 * @property string $buyer_email                            买家邮箱
 * @property string $request_cancel_time                    卖家请求取消订单的时间
 * @property string $cancellation_initiator                 取消订单的发起者: SELLER|BUYER|SYSTEM
 * @property string $cancel_order_sla_time                  平台指定的订单自动取消时间
 * @property string $cancel_reason                          取消原因
 * @property string $cancel_time                            订单更新为已取消的时间
 * @property string $collection_due_time                    若订单状态未更新为 IN_TRANSIT，则超过此时间订单自动取消
 * @property string $collection_time                        订单状态更改为 IN_TRANSIT 的时间
 * @property int    $delivery_option_id                     配送选项 ID (映射卖家配置的物流发货模板)
 * @property string $delivery_option_name                   配送选项名称: Economy Shipping|Standard Shipping|Express Shipping
 * @property string $delivery_option_required_delivery_time 订单应在此时间之前送达
 * @property string $delivery_sla_time                      平台指定的最迟交付时间
 * @property string $delivery_time                          订单状态更改为 DELIVERED 的时间
 * @property string $delivery_type                          配送类型: HOME_DELIVERY|COLLECTION_POINT
 * @property string $delivery_due_time                      交付截止时间 (未交付订单将被取消)
 * @property string $auto_combine_group_id                  直播期间为同一客户订单分配的标识符 (用于订单组合)
 * @property array  $handling_duration                      订单处理时长详情 (对象格式)
 * @property bool   $has_updated_recipient_address          收件人地址是否已更新
 * @property bool   $is_buyer_request_cancel                买家是否有取消请求待处理
 * @property bool   $is_cod                                 是否货到付款
 * @property bool   $is_on_hold_order                       是否已更改为 ON_HOLD 状态
 * @property bool   $is_replacement_order                   是否替换订单
 * @property int    $replaced_order_id                      被替换订单的 ID
 * @property bool   $is_sample_order                        是否样品订单
 * @property string $order_type                             订单类型: ZERO_LOTTERY|PRE_ORDER|MADE_TO_ORDER|BACK_ORDER
 * @property string $paid_time                              订单支付时间
 * @property array  $payment                                支付信息详情
 * @property string $payment_method_name                    支付方式名称
 * @property string $pick_up_cut_off_time                   东南亚地区: 为避免 LDR，包裹需在此时间之前被取走
 */
class TkOriginalOrder extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    public const SHIPPING_TYPE_TIKTOK = 'TIKTOK';
    public const SHIPPING_TYPE_SELLER = 'SELLER';
    public const AWAITING_SHIPMENT = 'AWAITING_SHIPMENT';
    public const AWAITING_COLLECTION = 'AWAITING_COLLECTION';
    public const CANCELLED = 'CANCELLED';
    public const SPLIT_TAG = 'SPLIT';
    public const COMBINE_TAG = 'COMBINED';
    public const NORMAL_TAG = 'NORMAL';
    public const STATE_UNDISTRIBUTED = 'UNDISTRIBUTED';
    public const STATE_DISTRIBUTED = 'DISTRIBUTED';
    public const STATE_EXCEPTION = 'EXCEPTION';
    public const STATE_BULK_ORDER_CONFIRM_FAIL = 'BULK_ORDER_CONFIRM_FAIL';
    public const STATE_ORDER_CONFIRM_FAIL = 'ORDER_CONFIRM_FAIL';
    public const STATE_SHIPPING_FAILED = 'SHIPPING_FAILED';
    public const STATE_PACKAGE_CHANGE = 'PACKAGE_CHANGE';
    public const STATE_ADMIN_DELETE = 'ADMIN_DELETE';
    public const FEEDBACK_SUCCESS = 'FEEDBACK_SUCCESS';
    public const FEEDBACK_FAILED = 'FEEDBACK_FAILED';

    protected $fillable = [
        'tk_pull_order_log_id',                        // TK拉取订单日志 ID
        'third_party_shop_info_id',                    // 第三方店铺信息 ID
        'tk_order_id',                                 // TK订单 ID
        'user_id',                                     // 至美通用户 ID
        'tk_warehouse_id',                             // TK仓库 ID
        'warehouse_code',                              // 至美通仓库编码
        'fulfillment_type',                            // 履约类型: FULFILLMENT_BY_SELLER|FULFILLMENT_BY_TIKTOK|DILAYANI_TOKOPEDIA
        'shipping_type',                               // 运输类型: TIKTOK 卖家从抖音获取运单标签|SELLER 卖家自行发货
        'split_or_combine_tag',                        // 指示订单是拆分还是合并: COMBINED|SPLIT
        'status',                                      // 订单状态: UNPAID|ON_HOLD|AWAITING_SHIPMENT|PARTIALLY_SHIPPING|AWAITING_COLLECTION|IN_TRANSIT|DELIVERED|COMPLETED|CANCELLED
        'state',                                       // 订单处理状态
        'abnormal_reason',                             // 异常原因
        'abnormal_code',                               // 异常code
        'recipient_address',                           // 收货地址详情对象
        'packages',                                    // packages 数组
        'line_items',                                  // 订单条目详情数组
        'shipping_provider_id',                        // 当前货运提供商的 ID
        'shipping_provider',                           // 当前货运提供商名称
        'create_time',                                 // 订单创建时间
        'update_time',                                 // 订单更新时间
        'buyer_user_id',                               // 买家用户 ID
        'tracking_number',                             // 货运单号 (包裹发货后可用)
        'buyer_message',                               // 买家备注
        'buyer_email',                                 // 买家邮箱
        'request_cancel_time',                         // 卖家请求取消订单的时间
        'cancellation_initiator',                      // 取消订单的发起者: SELLER|BUYER|SYSTEM
        'cancel_order_sla_time',                       // 平台指定的订单自动取消时间
        'cancel_reason',                               // 取消原因
        'cancel_time',                                 // 订单更新为已取消的时间
        'collection_due_time',                         // 若订单状态未更新为 IN_TRANSIT，则超过此时间订单自动取消
        'collection_time',                             // 订单状态更改为 IN_TRANSIT 的时间
        'delivery_option_id',                          // 配送选项 ID (映射卖家配置的物流发货模板)
        'delivery_option_name',                        // 配送选项名称: Economy Shipping|Standard Shipping|Express Shipping
        'delivery_option_required_delivery_time',      // 订单应在此时间之前送达
        'delivery_sla_time',                           // 平台指定的最迟交付时间
        'delivery_time',                               // 订单状态更改为 DELIVERED 的时间
        'delivery_type',                               // 配送类型: HOME_DELIVERY|COLLECTION_POINT
        'delivery_due_time',                           // 交付截止时间 (未交付订单将被取消)
        'auto_combine_group_id',                       // 直播期间为同一客户订单分配的标识符 (用于订单组合)
        'handling_duration',                           // 订单处理时长详情 (对象格式)
        'has_updated_recipient_address',               // 收件人地址是否已更新
        'is_buyer_request_cancel',                     // 买家是否有取消请求待处理
        'is_cod',                                      // 是否货到付款
        'is_on_hold_order',                            // 是否已更改为 ON_HOLD 状态
        'is_replacement_order',                        // 是否替换订单
        'replaced_order_id',                           // 被替换订单的 ID
        'is_sample_order',                             // 是否样品订单
        'order_type',                                  // 订单类型: ZERO_LOTTERY|PRE_ORDER|MADE_TO_ORDER|BACK_ORDER
        'paid_time',                                   // 订单支付时间
        'payment',                                     // 支付信息详情
        'payment_method_name',                         // 支付方式名称
        'pick_up_cut_off_time',                        // 东南亚地区: 为避免 LDR，包裹需在此时间之前被取走
        'release_date',                                // 订单处理开始时间 (变更为 AWAITING_SHIPMENT 的时间)
        'rts_sla_time',                                // 平台指定的最迟发货时间
        'rts_time',                                    // 卖家发货调用 Ship Package API 成功的时间
        'seller_note',                                 // 卖家中心备注
        'shipping_due_time',                           // 若订单状态未更新为 AWAITING_COLLECTION，则超过此时间订单自动取消
        'tts_sla_time',                                // 平台指定的最迟取货时间
        'commerce_platform',                           // 印度尼西亚: 订单放置平台
        'cpf',                                         // 巴西: 发票号码
        'cpf_name',                                    // 巴西: 发票号码对应的名称
        'need_upload_invoice',                         // 巴西市场: 是否需要上传发票 (UNKNOWN|NEED_INVOICE|NO_NEED|INVOICE_UPLOADED)
        'fast_dispatch_sla_time',                      // 泰国/菲律宾: 为获得 NDD 次日送达激励的最晚收集时间
    ];

    protected $casts = [
        'recipient_address'             => 'array',
        'packages'                      => 'array',
        'line_items'                    => 'array',
        'payment'                       => 'array',
        'handling_duration'             => 'array',
        'has_updated_recipient_address' => 'boolean',
        'is_buyer_request_cancel'       => 'boolean',
        'is_cod'                        => 'boolean',
        'is_on_hold_order'              => 'boolean',
        'is_replacement_order'          => 'boolean',
        'is_sample_order'               => 'boolean',
    ];


    public function tkTkPullOrderLog(): BelongsTo
    {
        return $this->belongsTo(TkPullOrderLog::class);
    }

    public function thirdPartyShopInfo(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyShopInfo::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outboundOrders(): BelongsToMany
    {
        return $this
            ->belongsToMany(OutboundOrder::class, 'tk_order_outbound_order_maps', 'tk_original_order_id', 'outbound_order_id')
            ->using(TkOrderOutboundOrderMap::class)
            ->withTimestamps()
            ->withPivot(TkOrderOutboundOrderMap::$withPivot);
    }

    public function bulkOutboundOrders(): BelongsToMany
    {
        return $this
            ->belongsToMany(BulkOutboundOrder::class, 'tk_order_outbound_order_maps', 'tk_original_order_id', 'outbound_order_id')
            ->using(TkOrderOutboundOrderMap::class)
            ->withTimestamps()
            ->withPivot(TkOrderOutboundOrderMap::$withPivot);
    }
}
