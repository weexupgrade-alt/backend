<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;

class OutboundOrderDeliveryTempItem extends Model
{
    use HasSnowflakePrimary;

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
