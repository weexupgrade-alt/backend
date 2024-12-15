<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;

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
