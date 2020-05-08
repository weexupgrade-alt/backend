<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkOutboundOrderDeliveryBoxItem
 *
 * @property int $id
 * @property int $commodity_id
 * @property int $box_id
 * @property int $count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkOutboundOrderDeliveryBox $box
 * @property-read \App\BulkCommodity $commodity
 * @property-read mixed $s_k_u
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkOutboundOrderDeliveryBoxItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class BulkOutboundOrderDeliveryBoxItem extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['commodity_id', 'box_id', 'count'];

    protected $appends = ['SKU'];

    public function commodity()
    {
        return $this->belongsTo(
            BulkCommodity::class,
            'commodity_id'
        )->withTrashed();
    }

    public function box()
    {
        return $this->belongsTo(BulkOutboundOrderDeliveryBox::class, 'box_id');
    }

    public function getSKUAttribute()
    {
        return $this->commodity->SKU;
    }

    public function deliveryItem()
    {
        return $this->box->delivery
            ->items()
            ->where('commodity_id', $this->commodity_id)
            ->first();
    }
}
