<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/8/24
 * Time: 下午5:09
 */

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

/**
 * App\OutboundOrderDeliveryTempBox
 *
 * @property int $id
 * @property int $packing_material_id
 * @property string $meta
 * @property string $weight
 * @property string $height
 * @property int $used
 * @property int $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $commodity_id
 * @property int|null $box_number
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int|null $order_id 订单id
 */
class OutboundOrderDeliveryTempBox extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $table = 'outbound_order_temp_boxes';

    protected $fillable = [
        'delivery_id',
        'packing_material_id',
        'count',
        'weight',
        'height',
        'meta',
        'used',
        'status',
        'commodity_id',
        'box_number',
        'order_id',
    ];
}
