<?php

namespace App\Models\Temu;

use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryOrder
 * @package App\Models\Temu
 * @property int $user_id
 * @property string $cw_provider_code
 * @property string $cw_provider_name
 * @property string $cw_custom_code
 * @property string $platform
 * @property string $region_code
 * @property string $state_name
 * @property string $city_name
 * @property string $post_code
 * @property string $batch_group_id
 * @property array $batch_order_info_list
 * @property string $cw_access_token
 * @property string $cw_app_key
 * @property string $interface_type
 * @property string $source_app_key
 * @property string $target_app_key
 * @property string $scene_id
 * @property string $sign
 * @property Collection $splitOrders
 * @property Collection $fee_list
 * @property int $id
 */
class TemuQueryDeliveryFeeCalc extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',
        'cw_provider_code',
        'cw_provider_name',
        'cw_custom_code',
        'platform',
        'region_code',
        'state_name',
        'city_name',
        'post_code',
        'batch_group_id',
        'batch_order_info_list',
        'fee_list',
        'cw_access_token',
        'cw_app_key',
        'interface_type',
        'source_app_key',
        'target_app_key',
        'scene_id',
        'sign'
    ];

    protected $casts = [
        'batch_order_info_list' => 'array',
        'fee_list' => 'array'
    ];

    public function splitOrders(): HasMany
    {
        return $this->hasMany(TemuQueryDeliveryFeeCalcBatch::class, 'calc_id', 'id');
    }
}
