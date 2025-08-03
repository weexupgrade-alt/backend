<?php

namespace App;

use App\Services\Global\SingletonPool\PoolSetting;
use App\Services\Global\SingletonPool\PoolWarehouse;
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
        \App\Helper::deprecatedLog('Setting::get');
        $value = self::singleton($key);
        if ($value && $value->value) {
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

    public static function singleton($key)
    {
        \App\Helper::deprecatedLog('Setting::singleton');
        $sPool = PoolSetting::i();
        if (!$sPool->exists($key)) {
            $sPool->set($key, static::where('key', $key)->first() ?? new static());
        }
        return $sPool->get($key);
    }

    public static function set($key, $value, $name = '')
    {
        \App\Helper::deprecatedLog('Setting::set');
        $record = self::where('key', $key)->withTrashed()->first();
        if ($record) {
            if ($record->trashed()) {
                $record->restore();
            }

            $record->value = $value;
            return $record->save();
        } else {
            $setting = new self();
            $setting->key = $key;
            $setting->value = $value;
            $setting->name = $name;
            return $setting->save();
        }
    }
}
