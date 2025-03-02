<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\CommodityChangeLog
 *
 * @property int $id
 * @property int $commodity_id 产品id
 * @property string|null $user_type
 * @property int|null $user_id
 * @property string|null $url
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $old_SKU old SKU
 * @property string|null $new_SKU new SKU
 * @property string|null $old_barCode old barCode
 * @property string|null $new_barCode new barCode
 * @property string|null $old_declareValue old 申报价值
 * @property string|null $new_declareValue new 申报价值
 * @property string|null $old_weight old 重量
 * @property string|null $new_weight new 重量
 * @property string|null $old_length old 长
 * @property string|null $new_length new 长
 * @property string|null $old_width old 宽
 * @property string|null $new_width new 宽
 * @property string|null $old_height old 高
 * @property string|null $new_height new 高
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class CommodityChangeLog extends AppModel
{
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'commodity_change_logs';

    protected $fillable = [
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
