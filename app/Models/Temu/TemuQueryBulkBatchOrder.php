<?php

namespace App\Models\Temu;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;


/**
 * Class TemuQueryBulkBatchOrder
 * @package App\Models\Temu
 * @property int $id
 * @property string $cw_provider_code
 * @property string $cw_provider_name
 * @property string $cw_custom_code
 * @property string $uid
 * @property string $cw_app_key
 * @property string $cw_access_token
 * @property string $platform
 * @property string $sign
 * @property string $cw_warehouse_code
 * @property string $cw_warehouse_name
 * @property string $cw_warehouse_region_code
 * @property string $logistics_product
 * @property string $batch_order_no
 * @property string $estimated_delivery_time
 * @property string $estimated_shipping_time
 * @property array $order_list
 * @property string $create_order_ts
 * @property string $carrier_name
 * @property string $tracking_number
 * @property string $shipping_label
 * @property string $img_type
 * @property string $img_rotate_degree
 * @property string $carrier_service
 * @property TemuQueryBulkOrderLists $bulkOrderList
 */
class TemuQueryBulkBatchOrder extends Model implements Auditable
{
    use softDeletes;
    use AuditableTrait;

    protected $fillable = [
        'cw_provider_code',
        'cw_provider_name',
        'cw_custom_code',
        'user_id',
        'cw_app_key',
        'cw_access_token',
        'platform',
        'sign',
        'cw_warehouse_code',
        'cw_warehouse_name',
        'cw_warehouse_region_code',
        'logistics_product',
        'batch_order_no',
        'estimated_delivery_time',
        'estimated_shipping_time',
        'order_list',
        'create_order_ts',
        'carrier_name',
        'tracking_number',
        'shipping_label',
        'img_type',
        'img_rotate_degree',
        'carrier_service'
    ];


    /*
     *  这里描述一下 order_list  的数据结构
     *  或者不使用 cats,自定义 get 和 set 方法，对数据进行描述
    [
        {
        "cwSkuCode": "auto_sku_001",
        "orderSn": "o00002",
        "qty": 2
        }
    ]
    */
    protected $casts = [
        'order_list' => 'array'
    ];


    public function bulkOrderList(): HasMany
    {
        return $this->hasMany(TemuQueryBulkOrderLists::class, 'bulk_batch_id', 'id');
    }

}