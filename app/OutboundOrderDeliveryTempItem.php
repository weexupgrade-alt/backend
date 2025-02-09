<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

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
