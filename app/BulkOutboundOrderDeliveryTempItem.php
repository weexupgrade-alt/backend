<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class BulkOutboundOrderDeliveryTempItem extends Model
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;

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
