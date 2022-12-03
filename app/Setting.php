<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class Setting extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $casts = [
        'value' => 'array',
    ];

    const SHPPING_CHANNEL_CONFIG_PREFIX = 'shipping-channel-config-';

    public static function get($key, $default = null)
    {
        $value = self::where('key', $key)->first();
        if ($value) {
            $value = $value->value;
        } else {
            $value = $default;
        }

        return $value;
    }

    public static function set($key, $value, $name = '')
    {
        $record = self::where('key', $key)->first();
        if ($record) {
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
