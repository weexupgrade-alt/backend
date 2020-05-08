<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * App\BulkOutboundOrderDeliveryTempItem
 *
 * @property int $id
 * @property int $delivery_id
 * @property int $count
 * @property int $commodity_id
 * @property float $weight
 * @property float $width
 * @property float $height
 * @property float $length
 * @property float $volume
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereDeliveryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereVolume($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempItem whereWidth($value)
 * @mixin \Eloquent
 */
class BulkOutboundOrderDeliveryTempItem extends Model
{
    protected $fillable = [
        'commodity_id',
        'delivery_id',
        'count',
        'weight',
        'width',
        'height',
        'length',
        'volume',
    ];
}
