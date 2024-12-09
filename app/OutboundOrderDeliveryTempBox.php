<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/8/24
 * Time: 下午5:09
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;

class OutboundOrderDeliveryTempBox extends Model
{
    use HasSnowflakePrimary;
    use SoftDeletes;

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
