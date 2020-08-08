<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class Setting extends Model implements Auditable
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;
    use \OwenIt\Auditing\Auditable;

    protected $casts = [
        'value' => 'array',
    ];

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
