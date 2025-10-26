<?php

namespace App\Models;

use App\Helper;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Redis;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\ChannelsRemoteExtraTable
 *
 * @property int $id
 * @property string $key 渠道key
 * @property mixed $remote_area 偏远地区，json格式
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */

// @codingStandardsIgnoreStart
class ChannelsRemoteAreaTable extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'channels_remote_area_table';

    protected $fillable = [
        'key',
        'remote_area',
    ];

    protected $casts = [
        'remote_area' => 'array',
    ];

    // 主服务是否切换为从文件获取数据
    public static bool $isGetDataForFile = false;

    // 用户面板是否从文件获取数据
    public static bool $isUserPanelGetDataForFile = true;

    public static function getRedisCacheKey()
    {
        return Helper::REDIS_KEY_PREFIX . 'channels_remote_area_table:key:%s';
    }

    public static function getDataForCache($key)
    {
        // 这里做个异常判断，如果拿取缓存失败，抛出异常
        try {
            if (!config('global_cache.shipping_table')) {
                return null;
            }
            $key = sprintf(self::getRedisCacheKey(), $key);
            $cacheValue = Redis::get($key);
            if (!empty($cacheValue)) {
                $cacheValue = json_decode($cacheValue, true);
                return $cacheValue['record']['remote_area'];
            }
            return null;
        } catch (\Exception $e) {
            // 拿取异常信息推送飞书
            $content = '从缓存拿取偏远地区表异常，异常信息：' . $e->getMessage() . PHP_EOL;
            $content .= 'key：' . $key . PHP_EOL;
            // 截断堆栈的前 100位
            $content .= '堆栈：' . substr($e->getTraceAsString(), 0, 100) . PHP_EOL;
            $feishuMsg = Helper::sendNorm(new ChannelsRemoteAreaTable(), $content);
            Feishu::sendNotifyText($feishuMsg);
            // 随后继续将异常抛出
            throw $e;
        }
    }

    public static function getDataForSql($key)
    {
        // 这里要做个异常判断，如果拿取数据有异常的话，则抛出异常，从最基础的文件读取
        try {
            $query = ChannelsRemoteAreaTable::query()
                ->where([
                    'key' => $key,
                ]);
            /** @var ChannelsRemoteAreaTable $data */
            $data = $query->first();
            /** @phpstan-ignore-next-line */
            if (!empty($data)) {
                // 在返回之前处理生效时间
                return $data->remote_area;
            }
            /** @phpstan-ignore-next-line */
            return null;
        } catch (\Exception $e) {
            // 拿取异常信息推送飞书
            $content = '从数据库拿取偏远地区异常，异常信息：' . $e->getMessage() . PHP_EOL;
            $content .= 'key：' . $key . PHP_EOL;
            // 截断堆栈的前 100位
            $content .= '堆栈：' . substr($e->getTraceAsString(), 0, 100) . PHP_EOL;
            $feishuMsg = Helper::sendNorm(new ChannelsRemoteAreaTable(), $content);
            Feishu::sendNotifyText($feishuMsg);
            // 随后继续将异常抛出
            throw $e;
        }
    }

    /**
     * 从文件中拿取数据
     */
    public static function getDataForFile($key)
    {
        if (empty($key)) {
            return null;
        }
        // 从文件去拿取分区表
        $zoneTableFilePath = config('shipping.remote_area_zone');
        if (!$zoneTableFilePath) {
            return null;
        }
        return $zoneTableFilePath[$key];
    }

    public static function getData($key)
    {
        // 这里做个判断，如果是切换为从文件获取数据，则从文件来拿取数据
        if (self::$isGetDataForFile) {
            return self::getDataForFile($key);
        }
        // 拿取数据，有缓存拿缓存，无缓存拿sqls
        // 这里做个保底机制，如果出现异常，则从最基础的文件中去拿取数据
        try {
            return self::getDataForCache($key) ?? self::getDataForSql($key);
        } catch (\Exception $e) {
            return self::getDataForFile($key);
        }
    }
}
// @codingStandardsIgnoreEnd
