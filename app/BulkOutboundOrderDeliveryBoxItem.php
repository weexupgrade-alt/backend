<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkOutboundOrderDeliveryBoxItem extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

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
