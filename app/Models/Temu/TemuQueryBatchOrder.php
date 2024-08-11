<?php

namespace App\Models\Temu;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;


/**
 * Class TemuQueryBatchOrder
 * @package App\Models\Temu
 * @property int $id
 * @property string $cw_provider_code
 * @property string $cw_provider_name
 * @property string $cw_custom_code
 * @property string $uid
 * @property string $sign
 * @property string $cw_app_key
 * @property string $cw_access_token
 * @property string $platform
 * @property string $cw_warehouse_code
 * @property string $cw_warehouse_name
 * @property string $cw_warehouse_region_code
 * @property string $logistics_product
 * @property string $batch_order_no
 * @property string $estimated_delivery_time
 * @property string $estimated_shipping_time
 * @property array $order_list
 * @property array $consignee
 * @property TemuQueryOrderLists $orderList
 */
class TemuQueryBatchOrder extends Model implements Auditable
{

    use softDeletes;
    use AuditableTrait;

    protected $fillable = [
        'cw_provider_code',
        'cw_provider_name',
        'cw_custom_code',
        'user_id',
        'sign',
        'cw_app_key',
        'cw_access_token',
        'platform',
        'cw_warehouse_code',
        'cw_warehouse_name',
        'cw_warehouse_region_code',
        'logistics_product',
        'batch_order_no',
        'estimated_delivery_time',
        'estimated_shipping_time',
        'order_list',
        'consignee',
    ];

    /*
     *  这里描述一下 order_list consignee 的数据结构
     *  或者不使用 cats,自定义 get 和 set 方法，对数据进行描述
    [
        {
        "cwSkuCode": "auto_sku_001",
        "orderSn": "o00002",
        "qty": 2
        }
    ]
    {
        "addressLine1": "address1 Postfiliale 560",
        "addressLine2": "",
        "cityName": "Mayo",
        "email": "1receivertest@w.com.cn",
        "houseNo": "12345",
        "mobile": "1234567890",
        "postCode": "32066",
        "receiptName": "apitestlong001",
        "regionCode": "US",
        "stateName": "FL"
    }
    */
    protected $casts = [
        'order_list' => 'array',
        'consignee' => 'array',
    ];


    public function orderList(): HasMany
    {
        return $this->hasMany(TemuQueryOrderLists::class, 'batch_id', 'id');
    }


}