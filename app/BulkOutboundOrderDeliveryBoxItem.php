<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class BulkOutboundOrderDeliveryBoxItem
 * @package App
 * @property int $id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \App\BulkCommodity $commodity
 * @method   \App\BulkOutboundOrderDelivery delivery()
 * @method   \App\BulkOutboundOrderDeliveryBoxItem items()
 *
 */
class BulkOutboundOrderDeliveryBoxItem extends Model implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['commodity_id', 'box_id', 'count'];

    protected $appends = [];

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
