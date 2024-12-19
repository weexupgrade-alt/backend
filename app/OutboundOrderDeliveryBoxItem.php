<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class BulkOutboundOrderDeliveryBoxItem
 * @package App
 * @property int $id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \App\Commodity $commodity
 * @method   \App\OutboundOrderDelivery delivery()
 * @method   \App\OutboundOrderDeliveryBoxItem items()
 * @property OutboundOrderDeliveryBox $box
 *
 */
class OutboundOrderDeliveryBoxItem extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = ['commodity_id', 'box_id', 'count'];

    protected $table = 'outbound_order_box_items';

    protected $appends = [];

    public function commodity()
    {
        return $this->belongsTo(
            Commodity::class,
            'commodity_id'
        )->withTrashed();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function box()
    {
        return $this->belongsTo(OutboundOrderDeliveryBox::class, 'box_id');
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
