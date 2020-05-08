<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/8/24
 * Time: 下午5:09
 */

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * App\BulkOutboundOrderDeliveryTempBox
 *
 * @property int $id
 * @property int $delivery_id
 * @property int $packing_material_id
 * @property string $meta
 * @property float $weight
 * @property float $height
 * @property int $used
 * @property int $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $commodity_id
 * @property int|null $box_number
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereBoxNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereDeliveryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox wherePackingMaterialId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereUsed($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryTempBox whereWeight($value)
 * @mixin \Eloquent
 */
class BulkOutboundOrderDeliveryTempBox extends Model
{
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
    ];
}
