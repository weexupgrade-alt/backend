<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommodityChangeLog extends AppModel
{
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'commodity_change_logs';

    protected $fillable = [
        'data_type',
        'commodity_id',
        'user_type',
        'user_id',
        'url',
        'ip_address',
        'user_agent',
        'old_SKU',
        'new_SKU',
        'old_barCode',
        'new_barCode',
        'old_declareValue',
        'new_declareValue',
        'old_weight',
        'new_weight',
        'old_length',
        'new_length',
        'old_width',
        'new_width',
        'old_height',
        'new_height',
    ];
}
