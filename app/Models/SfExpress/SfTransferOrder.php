<?php

namespace App\Models\SfExpress;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\SfTransferOrderConfirmStatus;
use App\OutboundOrder;
use App\ShippingOrder;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int                $id
 * @property string|null        $outbound_order_id                 出库单号
 * @property int|null           $sf_user_id                        顺丰用户ID
 * @property int|null           $user_id                           创建用户ID
 * @property string|null        $state                             状态
 * @property string|null        $delete_reason                     删除原因
 * @property string|null        $abnormal_reason                   异常原因
 * @property string|null        $transaction_id                    交易ID
 * @property string|null        $company_code                      公司代码
 * @property bool|null          $is_transport                      是否转运
 * @property string|null        $warehouse_code                    仓库代码
 * @property string|null        $sf_order_type                     顺丰订单类型
 * @property string|null        $erp_order                         ERP订单号
 * @property string|null        $shipment_id                       发运单号
 * @property string|null        $order_note                        订单备注
 * @property string|null        $package_note                      包裹备注
 * @property string|null        $trade_order_date_time             交易订单时间
 * @property string|null        $pay_date_time                     支付时间
 * @property string|null        $company_note                      公司备注
 * @property string|null        $shop_name                         店铺名称
 * @property string|null        $trade_platform                    交易平台
 * @property string|null        $trade_order                       交易订单号
 * @property int|null           $complete_delivery                 是否整单发货
 * @property int|null           $delivery_requested                是否要求送货上门
 * @property string|null        $payment_method                    支付方式
 * @property float|null         $freight                           运费
 * @property float|null         $order_total_amount                订单总金额
 * @property float|null         $order_discount                    订单优惠金额
 * @property float|null         $actual_amount                     实际支付金额
 * @property string|null        $scheduled_ship_date               计划发货日期
 * @property int|null           $is_invoice                        是否需要发票
 * @property string|null        $invoice_content                   发票内容
 * @property int|null           $priority                          优先级别
 * @property string|null        $receiver_to                       收件人称谓
 * @property string|null        $receiver_company                  收件人公司名称
 * @property string|null        $receiver_name                     收件人姓名
 * @property string|null        $receiver_email                    收件人电子邮箱
 * @property string|null        $receiver_zip_code                 收件人邮编
 * @property string|null        $receiver_mobile                   收件人手机号码
 * @property string|null        $receiver_phone                    收件人电话号码
 * @property string|null        $receiver_country                  收件人国家
 * @property string|null        $receiver_province                 收件人省份
 * @property string|null        $receiver_city                     收件人城市
 * @property string|null        $receiver_city_code                收件人城市代码
 * @property string|null        $receiver_area                     收件人区县
 * @property string|null        $receiver_address                  收件人详细地址
 * @property string|null        $sender_company                    寄件人公司名称
 * @property string|null        $sender_name                       寄件人姓名
 * @property string|null        $sender_email                      寄件人电子邮箱
 * @property string|null        $sender_zip_code                   寄件人邮编
 * @property string|null        $sender_mobile                     寄件人手机号码
 * @property string|null        $sender_phone                      寄件人电话号码
 * @property string|null        $sender_country                    寄件人国家
 * @property string|null        $sender_province                   寄件人省份
 * @property string|null        $sender_city                       寄件人城市
 * @property string|null        $sender_city_code                  寄件人城市代码
 * @property string|null        $sender_area                       寄件人区县
 * @property string|null        $sender_address                    寄件人详细地址
 * @property string|null        $dept_code                         部门代码
 * @property string|null        $carrier                           承运商代码
 * @property string|null        $carrier_product                   承运商产品代码
 * @property string|null        $waybill_no                        运单号
 * @property string|null        $route_numbers                     路由号
 * @property string|null        $payment_of_charge                 付款方式
 * @property string|null        $monthly_account                   月结账号
 * @property string|null        $payment_district                  付款地区
 * @property string|null        $return_service                    退件服务
 * @property string|null        $return_tracking                   退件运单号
 * @property string|null        $msg_security_code                 信息安全码
 * @property string|null        $carrier_attr1                     承运商属性1
 * @property string|null        $carrier_attr2                     承运商属性2
 * @property string|null        $carrier_attr3                     承运商属性3
 * @property string|null        $delivery_date                     送货日期
 * @property string|null        $ident_zno                         顺丰电子面单号
 * @property string|null        $marker_value                      标记值
 * @property string|null        $customs_type                      报关类型
 * @property string|null        $customs_batch                     报关批次
 * @property string|null        $customs_no                        报关单号
 * @property string|null        $tax_payment_of_charge             税款支付方式
 * @property string|null        $tax_account                       税款月结账号
 * @property string|null        $user_stamp                        操作人
 * @property string|null        $waybill_no_print_label_url        电子面单打印地址
 * @property string|null        $waybill_no_print_invoice_url      发票打印地址
 * @property string|null        $waybill_no_print_size             打印尺寸
 * @property string|null        $intl_waybill_no                   国际运单号
 * @property string|null        $erp_order_type                    ERP订单类型
 * @property string|null        $shop_id                           店铺ID
 * @property string|null        $required_delivery_date            要求送达日期
 * @property string|null        $buyer_company                     买家公司名称
 * @property string|null        $buyer_name                        买家姓名
 * @property string|null        $buyer_card_type                   买家证件类型
 * @property string|null        $buyer_card_no                     买家证件号码
 * @property string|null        $buyer_account_no                  买家账号
 * @property string|null        $buyer_email                       买家电子邮箱
 * @property string|null        $buyer_zip_code                    买家邮编
 * @property string|null        $buyer_mobile                      买家手机号码
 * @property string|null        $buyer_phone                       买家电话号码
 * @property string|null        $buyer_country                     买家国家
 * @property string|null        $buyer_province                    买家省份
 * @property string|null        $buyer_city                        买家城市
 * @property string|null        $buyer_area                        买家区县
 * @property string|null        $buyer_address                     买家详细地址
 * @property array|null         $order_added_services              订单增值服务
 * @property array|null         $carrier_added_services            承运商增值服务
 * @property array|null         $order_invoice                     发票信息
 * @property array|null         $order_fees                        费用明细
 * @property array|null         $order_parcel_customers            客户箱维度信息
 * @property array|null         $order_shop_infos                  商品店铺/报关信息
 * @property array|null         $order_details                     订单明细
 * @property array|null         $user_defs                         预留字段
 * @property string|null        $created_at
 * @property string|null        $updated_at
 * @property string|null        $deleted_at
 * @property OutboundOrder|null $outboundOrder
 * @property-read int           $status
 */
class SfTransferOrder extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;
    use StateMachine;

    public const STATE_DRAFT = 'draft';
    public const STATE_ACCEPTED = 'accepted';           // 10 接单成功
    public const STATE_SHIPPED = 'shipped';             // 50 发货完成
    public const STATE_CANCELLED = 'cancelled';         // 60 订单取消成功
    public const DELETE_REASON_SYSTEM_CONFIRM_FAIL = 'system_confirm_fail';
    // @codingStandardsIgnoreLine
    // public const DELETE_REASON_SYSTEM_ROLLBACK = 'system_rollback:label错误or追踪号错误';
    public const DELETE_REASON_ADMIN_DELETE = 'admin_delete';
    public const DELETE_REASON_SF_OPERATION = 'sf_operation';


    protected $fillable = [
        'outbound_order_id',
        'sf_user_id',
        'user_id',
        'state',
        'delete_reason',
        'abnormal_reason',
        'transaction_id',
        'company_code',
        'warehouse_code',
        'is_transport',
        'sf_order_type',
        'erp_order',
        'shipment_id',
        'order_note',
        'package_note',
        'trade_order_date_time',
        'pay_date_time',
        'company_note',
        'shop_name',
        'trade_platform',
        'trade_order',
        'complete_delivery',
        'delivery_requested',
        'payment_method',
        'freight',
        'order_total_amount',
        'order_discount',
        'actual_amount',
        'scheduled_ship_date',
        'is_invoice',
        'invoice_content',
        'priority',
        'receiver_to',
        'receiver_company',
        'receiver_name',
        'receiver_email',
        'receiver_zip_code',
        'receiver_mobile',
        'receiver_phone',
        'receiver_country',
        'receiver_province',
        'receiver_city',
        'receiver_city_code',
        'receiver_area',
        'receiver_address',
        'sender_company',
        'sender_name',
        'sender_email',
        'sender_zip_code',
        'sender_mobile',
        'sender_phone',
        'sender_country',
        'sender_province',
        'sender_city',
        'sender_city_code',
        'sender_area',
        'sender_address',
        'dept_code',
        'carrier',
        'carrier_product',
        'waybill_no',
        'route_numbers',
        'payment_of_charge',
        'monthly_account',
        'payment_district',
        'return_service',
        'return_tracking',
        'msg_security_code',
        'carrier_attr1',
        'carrier_attr2',
        'carrier_attr3',
        'delivery_date',
        'ident_zno',
        'marker_value',
        'customs_type',
        'customs_batch',
        'customs_no',
        'tax_payment_of_charge',
        'tax_account',
        'user_stamp',
        'waybill_no_print_label_url',
        'waybill_no_print_invoice_url',
        'waybill_no_print_size',
        'intl_waybill_no',
        'erp_order_type',
        'shop_id',
        'required_delivery_date',
        'buyer_company',
        'buyer_name',
        'buyer_card_type',
        'buyer_card_no',
        'buyer_account_no',
        'buyer_email',
        'buyer_zip_code',
        'buyer_mobile',
        'buyer_phone',
        'buyer_country',
        'buyer_province',
        'buyer_city',
        'buyer_area',
        'buyer_address',
        'order_added_services',
        'carrier_added_services',
        'order_invoice',
        'order_fees',
        'order_parcel_customers',
        'order_shop_infos',
        'order_details',
        'user_defs',
    ];

    /**
     * ================== 复合字段(JSON/数组)结构示例汇总 ==================
     * 说明:
     * 1. 标注 (必选)/(可选) 与接口规范一致；未出现的字段可省略。
     * 2. 所有示例均为推荐结构，实际存储为 JSON -> array（见 $casts）。
     * 3. 可选字段若无取值：可省略、null 或空字符串，根据业务需要统一。
     * 4. 单对象场景仍建议使用单元素数组，便于前后端统一处理。
     *
     * ------------------------------------------------------------------
     * 1) order_added_services 订单增值服务 (全部可选)
     * ------------------------------------------------------------------
     * order_added_services: [
     *   {
     *     "ServiceCode": "COD",        // 增值服务代码 (可选) 例: COD 代收货款
     *     "Attr01": "100.00",          // 增值服务值1 (可选) 例: 代收金额
     *     "Attr02": "CNY",             // 增值服务值2 (可选) 例: 币种
     *     "Attr03": null,              // 增值服务值3 (可选)
     *     "Attr04": null,              // 增值服务值4 (可选)
     *     "Attr05": null,              // 增值服务值5 (可选)
     *     "Attr06": null,              // 增值服务值6 (可选)
     *     "Attr07": null,              // 增值服务值7 (可选)
     *     "Attr08": null               // 增值服务值8 (可选)
     *   },
     *   {
     *     "ServiceCode": "INSURE",     // 增值服务代码 (可选) 保价
     *     "Attr01": "500.00",          // 保价金额 (可选)
     *     "Attr02": "CNY",             // 币种 (可选)
     *     "Attr03": "电子产品",         // 描述 (可选)
     *     "Attr04": null,              // 增值服务值4 (可选)
     *     "Attr05": null,              // 增值服务值5 (可选)
     *     "Attr06": null,              // 增值服务值6 (可选)
     *     "Attr07": null,              // 增值服务值7 (可选)
     *     "Attr08": null               // 增值服务值8 (可选)
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 2) carrier_added_services 承运商增值服务 (全部可选)
     * ------------------------------------------------------------------
     * carrier_added_services: [
     *   {
     *     "ServiceCode": "SIGN_CONFIRM",       // 增值服务代码 (可选) 例: 签收确认
     *     "Attr01": "EMAIL",                   // 增值服务值1 (可选) 通知方式
     *     "Attr02": "ops@example.com",         // 增值服务值2 (可选) 通知账户
     *     "Attr03": null,                      // 增值服务值3 (可选)
     *     "Attr04": null,                      // 增值服务值4 (可选)
     *     "Attr05": null,                      // 增值服务值5 (可选)
     *     "Attr06": null,                      // 增值服务值6 (可选)
     *     "Attr07": null,                      // 增值服务值7 (可选)
     *     "Attr08": null                       // 增值服务值8 (可选)
     *   },
     *   {
     *     "ServiceCode": "FRAGILE",    // (可选) 易碎标识
     *     "Attr01": "Y",               // (可选) 是否贴易碎标签
     *     "Attr02": null,              // 增值服务值2 (可选)
     *     "Attr03": null,              // 增值服务值3 (可选)
     *     "Attr04": null,              // 增值服务值4 (可选)
     *     "Attr05": null,              // 增值服务值5 (可选)
     *     "Attr06": null,              // 增值服务值6 (可选)
     *     "Attr07": null,              // 增值服务值7 (可选)
     *     "Attr08": null               // 增值服务值8 (可选)
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 3) order_invoice 发票信息 (字段全部可选)
     * ------------------------------------------------------------------
     * order_invoice: [
     *   {
     *     "InvoiceNo": "INV20240101001",            // 发票号 (可选)
     *     "InvoiceTitle": "上海某某电子商务有限公司",  // 发票抬头 (可选)
     *     "InvoiceDate": "2024-01-01"              // 出票时间 YYYY-MM-DD (可选)
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 4) order_fees 费用明细 (全部字段可选, 接口定义为字符串类型)
     * ------------------------------------------------------------------
     * order_fees: [
     *   {
     *     "ItemName": "蓝牙耳机",     // 商品名称 (可选)
     *     "HsnCode": "85176200",     // 海关编码 (可选)
     *     "Imei": null,              // 手机序列号 (可选)
     *     "Qty": "2",                // 数量 (可选)
     *     "GrossAmount": "300.00",   // 总价 (可选)
     *     "Uom": "PCS",              // 单位 (可选)
     *     "Discount": "30.00",       // 折扣 (可选)
     *     "NetAmount": "270.00",     // 折扣价 (可选)
     *     "TaxableValue": "270.00",  // 应税金额 (可选)
     *     "CgstRate": "9",           // 中央税费率 (可选)
     *     "CgstAmount": "24.30",     // 中央缴税额 (可选)
     *     "SgstRate": "9",           // 州税费率 (可选)
     *     "SgstAmount": "24.30",     // 州缴税额 (可选)
     *     "IgstRate": "0",           // 综合税费率 (可选)
     *     "IgstAmount": "0"          // 综合缴税额 (可选)
     *   },
     *   {
     *     "ItemName": "智能手机",
     *     "HsnCode": "85171300",
     *     "Imei": "866123456789012345",
     *     "Qty": "1",
     *     "GrossAmount": "1200.00",
     *     "Uom": "PCS",
     *     "Discount": "0",
     *     "NetAmount": "1200.00",
     *     "TaxableValue": "1200.00",
     *     "CgstRate": "9",
     *     "CgstAmount": "108.00",
     *     "SgstRate": "9",
     *     "SgstAmount": "108.00",
     *     "IgstRate": "0",
     *     "IgstAmount": "0"
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 5) order_parcel_customers 客户箱维度信息 (全部可选)
     * ------------------------------------------------------------------
     * order_parcel_customers: [
     *   {
     *     "ParcelNo": "PX001",                           // 客户箱号 (可选)
     *     "WaybillNo": "SF123456789CN",                  // 运单号 (可选)
     *     "ShippingmarkUrl": "https://cdn.example.com/mark/PX001.png", // 箱唛地址 (可选)
     *     "WaybillUrl": "https://cdn.example.com/waybill/SF123456789CN.pdf", // 面单地址 (可选)
     *     "WaybillUrlPrint": "1",                        // 是否打印预包装面单 1是2否 (可选)
     *     "BoxType": "BOX-MEDIUM",                       // 包材编码 (可选)
     *     "ItemCode": "SKU-001",                         // SKU 编号 (可选)
     *     "ItemName": "蓝牙耳机",                         // SKU 名称 (可选)
     *     "Qty": "2",                                    // SKU 数量 (可选)
     *     "FnItemCode": null,                            // 换标后SKU编码 (可选)
     *     "FnItemName": null,                            // 换标后SKU名称 (可选)
     *     "FnItemQty": null,                             // 换标后SKU数量 (可选)
     *     "ChangeMarkType": "0",                         // 换标类型0/1/2/3 (可选)
     *     "LineNo": "1"                                  // 行号 (可选)
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 6) order_shop_infos 商品店铺/报关信息 (全部可选)
     * ------------------------------------------------------------------
     * order_shop_infos: [
     *   {
     *     "SkuNo": "SKU-001",              // sku编码 (可选)
     *     "ContentId": "CNT10001",         // 托寄物Id (可选)
     *     "ContentName": "无线蓝牙耳机",     // 托寄物名称 (可选)
     *     "Brand": "SOUNDMAX",             // 品牌 (可选)
     *     "Code": "HEADSET-BT-01",         // 托寄物Code (可选)
     *     "CountryOfOrigin": "CN",         // 原产国二字码 (可选)
     *     "HsCode": "85176200",            // hs编码 (可选)
     *     "ClassId": "AUDIO",              // 类别 (可选)
     *     "Quantity": "2",                 // 数量 (可选)
     *     "UnitPrice": "150.00",           // 单价 (可选)
     *     "Model": "X2 PRO",               // 规格 (可选)
     *     "Material": "ABS+硅胶",           // 材质 (可选)
     *     "Used": "Music",                 // 用途 (可选)
     *     "Style": "TWS",                  // 款式 (可选)
     *     "ContentUrl": "https://shop.example.com/p/sku-001", // 商品链接 (可选)
     *     "PayUnitPrice": "135.00",        // 实付单价 (可选)
     *     "CurrencyCode": "CNY"            // 币种 (可选)
     *   }
     * ]
     *
     * ------------------------------------------------------------------
     * 7) order_details 订单明细 (含必选字段)
     * ------------------------------------------------------------------
     * order_details: [
     *   {
     *     "ErpOrderLineNum": "1",      // ERP行号 (必选) 同单内唯一
     *     "SkuNo": "SKU-001",          // 商品编码 (必选)
     *     "ItemName": "无线蓝牙耳机",    // 商品名称 (可选)
     *     "ItemUom": "EA",             // 商品单位 (可选) 默认 EA
     *     "ItemQuantity": 2,           // 数量 (必选) Number(19,5)
     *     "ItemPrice": 150.00,         // 单价 (可选) Number(19,5)
     *     "ItemInputPrice": 120.00,    // 商品进价 (可选)
     *     "PackingCategory": "STANDARD", // 包装类别 (可选)
     *     "BomAction": "N",            // 是否组合商品 Y/N (可选, 默认N)
     *     "IsPresent": "N",            // 是否赠品 Y/N (可选, 默认N)
     *     "IsVirtualProduct": "N",     // 是否虚拟商品 Y/N (可选, 默认N)
     *     "InventoryStatus": "10",     // 库存状态10正品20次品 (可选)
     *     "Lot": null,                 // 批号 (可选)
     *     "Note": "首批订单",          // 明细备注 (可选)
     *     "CurrencyCode": "CNY",      // 币种 (可选)
     *     "LotAttr1": null,           // 批号属性1 (可选)
     *     "LotAttr2": null,           // 批号属性2 (可选)
     *     "LotAttr3": null,           // 批号属性3 (可选)
     *     "LotAttr4": null,           // 批号属性4 (可选)
     *     "LotAttr5": null,           // 批号属性5 (可选)
     *     "LotAttr6": null,           // 批号属性6 (可选)
     *     "LotAttr7": null,           // 批号属性7 (可选)
     *     "LotAttr8": null,           // 批号属性8 (可选)
     *     "LotAttr9": null,           // 批号属性9 (可选)
     *     "LotAttr10": null,          // 批号属性10 (可选)
     *     "LotAttr11": null,          // 批号属性11 (可选)
     *     "LotAttr12": null,          // 批号属性12 (可选)
     *     "UseDef1": null,            // 预留字段1 (可选)
     *     "UseDef2": null,            // 预留字段2 (可选)
     *     "UseDef3": null,            // 预留字段3 (可选)
     *     "UseDef4": null,            // 预留字段4 (可选)
     *     "UseDef5": null,            // 预留字段5 (可选)
     *     "UseDef6": null,            // 预留字段6 (可选)
     *     "UseDef7": null,            // 预留字段7 (可选)
     *     "UseDef8": null             // 预留字段8 (可选)
     *   },
     *   {
     *     "ErpOrderLineNum": "2",      // (必选)
     *     "SkuNo": "SKU-002",          // (必选)
     *     "ItemQuantity": 5,           // (必选)
     *     "ItemName": "数据线",         // (可选)
     *     "ItemUom": "EA",             // (可选)
     *     "ItemPrice": 10.00,          // (可选)
     *     "ItemInputPrice": 7.50,      // (可选)
     *     "IsPresent": "Y",            // 赠品 (可选)
     *     "InventoryStatus": "10",     // (可选)
     *     "CurrencyCode": "CNY"        // (可选)
     *     // 其余可选字段省略
     *   }
     * ]
     *
     * 校验结果: 上述示例字段名称 & 必选/可选标记与当前接口描述一致；数值型(Number)示例使用数字，其余按规范为字符串或可为 null。
     */

    protected $casts = [
        'order_added_services'   => 'array',
        'carrier_added_services' => 'array',
        'order_invoice'          => 'array',
        'order_fees'             => 'array',
        'order_parcel_customers' => 'array',
        'order_shop_infos'       => 'array',
        'order_details'          => 'array',
        'user_defs'              => 'array',
        'is_transport'           => 'boolean'
    ];


    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $events = [
            [
                'name'  => 'accept',
                'from'  => static::STATE_DRAFT,
                'to'    => static::STATE_ACCEPTED,
                'after' => function () {
                    $this->confirmTransferOutboundOrder();
                }
            ],
            [
                'name' => 'confirm_fail',
                'from' => static::STATE_ACCEPTED,
                'to'   => static::STATE_DRAFT,
            ],
            [
                'name' => 'ship',
                'from' => static::STATE_ACCEPTED,
                'to'   => static::STATE_SHIPPED,
            ],
            [
                'name'  => 'cancel',
                'from'  => [static::STATE_DRAFT, static::STATE_ACCEPTED],
                'to'    => static::STATE_CANCELLED,
                'after' => function () {
                    // 取消后续操作
                    $this->afterCancel();
                }
            ],
        ];

        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }


    public static function getStatesList(): array
    {
        return [
            self::STATE_DRAFT,
            self::STATE_ACCEPTED,
            self::STATE_SHIPPED,
            self::STATE_CANCELLED
        ];
    }


    public function outboundOrder(): HasOne
    {
        return $this->hasOne(OutboundOrder::class, 'id', 'outbound_order_id')->where('order_type', ShippingOrder::TYPE_TRANSFER);
    }

    public function sfUser(): BelongsTo
    {
        return $this->belongsTo(SfUser::class, 'sf_user_id', 'id');
    }

    public function getStatusAttribute(): int
    {
        return self::getStateMapCode($this->currentState());
    }

    /**
     * @desc 映射顺丰订单状态码和至美通订单状态码
     *
     * @param  string  $state
     *
     * @return int
     */
    public static function getStateMapCode(string $state): int
    {
        // 300  等待拣货
        // 500  拣货完成
        // 650  复核完成
        // 700  打包完成
        // 900  出库完成
        $map = [
            self::STATE_ACCEPTED  => 300,
            self::STATE_SHIPPED   => 900,
            self::STATE_CANCELLED => 60  // 这个没有
        ];
        return $map[$state] ?? -1;
    }


    /**
     * @desc 确认大宗三方上传订单
     * @return void
     * @throws LogicException
     */
    public function confirmTransferOutboundOrder(): void
    {
        if ($this->outboundOrder) {
            SfTransferOrderConfirmStatus::dispatch($this, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:transfer-order-confirm-status')->afterCommit();
        } else {
            throw new LogicException('Sf Transfer order does not exist');
        }
    }


    /**
     * @desc 取消后续操作 删除顺丰订单&大宗三方上传订单
     * @return void
     */
    public function afterCancel(): void
    {
        $this->outboundOrder->delete();
        $this->delete();
    }
}
