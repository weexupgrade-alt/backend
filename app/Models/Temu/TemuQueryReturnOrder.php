<?php

namespace App\Models\Temu;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;


/**
 * Class TemuQueryReturnOrder
 * @package App\Models\Temu
 * @property int $id
 * @property int $user_id
 * @property string $cw_provider_code
 * @property string $cw_provider_name
 * @property string $cw_custom_code
 * @property string $cw_app_key
 * @property string $cw_access_token
 * @property string $platform
 * @property string $sign
 * @property string $return_order_no
 * @property string $cw_warehouse_code
 * @property string $logistics_provider_name            // 物流商名称
 * @property string $waybill_sn                         // 运单号
 * @property array $auxiliary_waybill_sn_list           // 辅助运单号列表
 * @property array $recipient_address                   // 收件人地址
 * @property array $return_goods_list                   // 退货商品列表
 * @property array $package_info                        // 包裹信息
 * @property string $return_orderable_type
 * @property int $return_orderable_id
 */
class TemuQueryReturnOrder extends Model implements Auditable
{
    use softDeletes;
    use AuditableTrait;

    //退货处理方式，可选值：
    //SA：直接上架
    //NS：新品拍照上架（依新品上架后商家再
    //处理）
    //QC：质检上架
    //DE：销毁
    public const HANDLE_METHOD = [
        'SA' => '直接上架',
        'NS' => '新品拍照上架',
        'QC' => '质检上架',
        'DE' => '销毁',
    ];


    protected $fillable = [
        'user_id',
        'cw_provider_code',
        'cw_provider_name',
        'cw_custom_code',
        'cw_app_key',
        'cw_access_token',
        'platform',
        'sign',
        'return_order_no',                  // 退货单号
        'cw_warehouse_code',                // 仓库编码证仓的实际仓库代码，多个 CW 不同仓，或商家设置的默认退货地址关联的仓有多个时，该值为空
        'logistics_provider_name',
        'waybill_sn',
        'auxiliary_waybill_sn_list',
        'recipient_address',
        'return_goods_list',
        'package_info',
        'return_orderable_type',
        'return_orderable_id',
    ];


    /**
     * 描述 jsonb 字段的数据结构
     * "recipientAddress": {
     *   "name": "string",
     *   "email": "string",
     *   "phone": "string",
     *   "regionShort1": "string",
     *   "regionName2": "string",
     *   "regionName3": "string",
     *   "regionName4": "string",
     *   "postcode": "string",
     *   "houseNo": "string",
     *   "addressLine1": "string",
     *   "addressLine2": "string"
     * },
     * "returnGoodsList": [
     *   {
     *     "batchOrderNo": "test-batch-order-no-001",
     *     "handleMethod": "NS",
     *     "productCode": "1231231231",
     *     "productNum": 1
     *   },
     *   {
     *     "batchOrderNo": "test-batch-order-no-002",
     *     "handleMethod": "NS",
     *     "productCode": "1231231232",
     *     "productNum": 2
     *   }
     * ]
     */
    protected $casts = [
        'auxiliary_waybill_sn_list' => 'json',
        'recipient_address' => 'json',
        'return_goods_list' => 'json',
        'package_info' => 'json',
    ];


    public function returnOrderable(): MorphTo
    {
        return $this->morphTo();
    }

}