<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class ChannelsConfig extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'channels_config';

    protected $casts = [
        'api_params' => 'array',
        'extra_params' => 'array',
        'remote_extra_price' => 'array',
        'enabled_parameters' => 'array',
    ];

    /**
     * @param $key // 对应渠道 key
     * @param $channelKey // 对应渠道的字段
     * @param $channelValue // 对应渠道的值
     * @return bool
     * 有对应字段才更新
     */
    public static function set($key, $channelKey, $channelValue): bool
    {
        $record = self::query()->where('key', $key)->first();
        if (isset($record->$channelKey)) {
            $record->$channelKey = $channelValue;
            return $record->save();
        }
        return false;
    }
}
