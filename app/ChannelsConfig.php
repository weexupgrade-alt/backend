<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Support\Facades\Schema;

class ChannelsConfig extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'channels_config';

    protected $casts = [
        'api_params' => 'array',
        'extra_params' => 'array',
        'remote_extra_price' => 'array',
        'enabled_parameters' => 'array',
        'label_image_params' => 'array',
        'label_watermark_params' => 'array',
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

        // 检查数据库表是否有该字段
        if ($record && Schema::hasColumn($record->getTable(), $channelKey)) {
            $record->$channelKey = $channelValue;
            return $record->save();
        }
        return false;
    }
}
