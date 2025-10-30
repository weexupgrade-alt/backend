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
 * @property int|null $warehouse_id 对应仓库，可以为null，为null的话按系统逻辑则是全仓库通用
 * @property mixed $remote_extra 偏远地区邮编表，json格式
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */

// @codingStandardsIgnoreStart
class ChannelsRemoteExtraTable extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'channels_remote_extra_table';

    protected $fillable = [
        'key',
        'warehouse_id',
        'remote_extra',
    ];

    protected $casts = [
        'remote_extra' => 'array',
    ];

    // 主服务是否切换为从文件获取数据
    public static bool $isGetDataForFile = false;

    // 用户面板是否从文件获取数据
    public static bool $isUserPanelGetDataForFile = true;

    public static function getRedisCacheKey()
    {
        return Helper::REDIS_KEY_PREFIX . 'channels_remote_extra_table:key-warehouseId:%s%s';
    }

    public static function getDataForCache($key, $warehouseId)
    {
        // 这里做个异常判断，如果拿取缓存失败，抛出异常
        try {
            if (!config('global_cache.shipping_table')) {
                return null;
            }
            $warehouseId = $warehouseId === null ? '' : $warehouseId;
            $key = sprintf(self::getRedisCacheKey(), $key, $warehouseId);
            $cacheValue = Redis::get($key);
            if (!empty($cacheValue)) {
                $cacheValue = json_decode($cacheValue, true);
                return $cacheValue['record']['remote_extra'];
            }
            return null;
        } catch (\Exception $e) {
            // 拿取异常信息推送飞书
            $content = '从缓存拿取偏远地区邮编表异常，异常信息：' . $e->getMessage() . PHP_EOL;
            $content .= 'key：' . $key . PHP_EOL;
            $content .= 'warehouse_id：' . $warehouseId . PHP_EOL;
            // 截断堆栈的前 100位
            $content .= '堆栈：' . substr($e->getTraceAsString(), 0, 100) . PHP_EOL;
            $feishuMsg = Helper::sendNorm(new ChannelsRemoteExtraTable(), $content);
            Feishu::sendNotifyText($feishuMsg);
            // 随后继续将异常抛出
            throw $e;
        }
    }

    public static function getDataForSql($key, $warehouseId)
    {
        // 这里要做个异常判断，如果拿取数据有异常的话，则抛出异常，从最基础的文件读取
        try {
            $query = ChannelsRemoteExtraTable::query()
                ->where([
                    'key' => $key,
                ]);

            if ($warehouseId === null) {
                $query = $query->whereNull('warehouse_id');
            } else {
                $query = $query->where('warehouse_id', $warehouseId);
            }
            /** @var ChannelsRemoteExtraTable $data */
            $data = $query->first();
            /** @phpstan-ignore-next-line */
            if (!empty($data)) {
                return $data->remote_extra;
            }
            /** @phpstan-ignore-next-line */
            return null;
        } catch (\Exception $e) {
            // 拿取异常信息推送飞书
            $content = '从数据库拿取偏远地区邮编表异常，异常信息：' . $e->getMessage() . PHP_EOL;
            $content .= 'key：' . $key . PHP_EOL;
            $content .= 'warehouse_id：' . $warehouseId . PHP_EOL;
            // 截断堆栈的前 100位
            $content .= '堆栈：' . substr($e->getTraceAsString(), 0, 100) . PHP_EOL;
            $feishuMsg = Helper::sendNorm(new ChannelsRemoteExtraTable(), $content);
            Feishu::sendNotifyText($feishuMsg);
            // 随后继续将异常抛出
            throw $e;
        }
    }

    /**
     * 从文件中拿取数据
     */
    public static function getDataForFile($remoteExtraTable)
    {
        if (empty($remoteExtraTable)) {
            return null;
        }
        // 从文件去拿取分区表
        $fileName = $remoteExtraTable;
        $zoneTableFilePath = config_path() . '/shipping/zone_tables/remote_extra/' . $fileName . '.csv';
        if (!file_exists($zoneTableFilePath)) {
            return null;
        }
        return ShippingChannel::readCsv($zoneTableFilePath);
    }

    public static function getData($key, $warehouseId, $remoteExtraTable)
    {
        // 这里做个判断，如果是切换为从文件获取数据，则从文件来拿取数据
        if (self::$isGetDataForFile) {
            return self::getDataForFile($remoteExtraTable);
        }
        // 拿取数据，有缓存拿缓存，无缓存拿sqls
        // 这里做个保底机制，如果出现异常，则从最基础的文件中去拿取数据
        try {
            return self::getDataForCache($key, $warehouseId) ?? self::getDataForSql($key, $warehouseId);
        } catch (\Exception $e) {
            return self::getDataForFile($remoteExtraTable);
        }
    }
}
// @codingStandardsIgnoreEnd
