<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;

class OutboundOrderDeliveryTempItem extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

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
