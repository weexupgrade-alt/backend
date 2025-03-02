<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

/**
 * App\OutboundOrderDeliveryTempItem
 *
 * @property int $id
 * @property int $count
 * @property int $commodity_id
 * @property string $weight
 * @property string $width
 * @property string $height
 * @property string $length
 * @property string $volume
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int|null $order_id 订单id
 */
class OutboundOrderDeliveryTempItem extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $table = 'outbound_order_temp_items';
    protected $fillable = [
        'commodity_id',
        'delivery_id',
        'count',
        'weight',
        'width',
        'height',
        'length',
        'volume',
        'order_id',
    ];
}
