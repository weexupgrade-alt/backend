<?php

namespace App;

use App\Services\Global\SequinModelGlobalCaching\SequinModelGlobalCacheable;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Support\Facades\Schema;

class ChannelsConfig extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    //引入全局中心缓存
    use SequinModelGlobalCacheable;

    /**
     * 配置全局缓存查询支持的字段。默认已有主键
     * @var array|string[]|null
     */
    protected array|null $globalCacheKeyColumns = ['key'];

    protected $table = 'channels_config';

    protected $casts = [
        'api_params' => 'array',
        'extra_params' => 'array',
        'remote_extra_price' => 'array',
        'enabled_parameters' => 'array',
        'label_image_params' => 'array',
        'label_watermark_params' => 'array',
        'lowest_price' => 'array',
        'busy_season_time_slot' => 'array',
        'busy_season_price' => 'array',
        'charge_service' => 'array',
        'province_extra_price' => 'array',
        'residential_extra_time' => 'array',
        'over_extra_price_and_rules' => 'array',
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
