<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Setting
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property array $value
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class Setting extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $casts = [
        'value' => 'array',
    ];

    public const SHPPING_CHANNEL_CONFIG_PREFIX = 'shipping-channel-config-';

    public static function get($key, $default = null)
    {
        $value = self::where('key', $key)->first();
        if ($value) {
            $value = $value->value;
        } else {
            $value = $default;
        }
        // 如有 extra_price_func ,去掉, 避免合并时报错
        if (isset($value['api_params']) && isset($value['api_params']['extra_price_func'])) {
            unset($value['api_params']['extra_price_func']);
        }

        return $value;
    }

    public static function set($key, $value, $name = '')
    {
        // 包含软删除的数据一起查
        $record = self::withTrashed()->where('key', $key)->first();
        if ($record) {
            // 如果是软删除的，先恢复
            if ($record->trashed()) {
                $record->restore();
            }
            // 更新值
            $record->value = $value;
            return $record->save();
        } else {
            // 正常插入
            $setting = new self();
            $setting->key = $key;
            $setting->value = $value;
            $setting->name = $name;
            return $setting->save();
        }
    }
}
