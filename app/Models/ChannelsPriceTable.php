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
 * App\Models\ChannelsPriceTable
 *
 * @property int $id
 * @property string $key 渠道key
 * @property int|null $warehouse_id 对应仓库，可以为null，为null的话按系统逻辑则是全仓库通用
 * @property mixed $price_table 价格表，json格式
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */

// @codingStandardsIgnoreStart
class ChannelsPriceTable extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'channels_price_table';

    protected $fillable = [
        'key',
        'warehouse_id',
        'price_table',
    ];

    protected $casts = [
        'price_table' => 'array',
    ];

    // 主服务是否切换为从文件获取数据
    public static bool $isGetDataForFile = false;

    // 用户面板是否从文件获取数据
    public static bool $isUserPanelGetDataForFile = true;

    public static function getRedisCacheKey()
    {
        return Helper::REDIS_KEY_PREFIX . 'channels_price_table:key-warehouseId:%s%s';
    }

    public static function getDataForCache($key, $warehouseId)
    {
        try {
            if (!config('global_cache.shipping_table')) {
                return null;
            }
            $warehouseId = $warehouseId === null ? '' : $warehouseId;
            $key = sprintf(self::getRedisCacheKey(), $key, $warehouseId);
            $cacheValue = Redis::get($key);
            if (!empty($cacheValue)) {
                $cacheValue = json_decode($cacheValue, true);
                return $cacheValue['record']['price_table'];
            }
            return null;
        } catch (\Exception $e) {
            // 拿取异常信息推送飞书
            $content = '从缓存拿取价格表异常，异常信息：' . $e->getMessage() . PHP_EOL;
            $content .= 'key：' . $key . PHP_EOL;
            $content .= 'warehouse_id：' . $warehouseId . PHP_EOL;
            // 截断堆栈的前 100位
            $content .= '堆栈：' . substr($e->getTraceAsString(), 0, 100) . PHP_EOL;
            $feishuMsg = Helper::sendNorm(new ChannelsPriceTable(), $content);
            Feishu::sendNotifyText($feishuMsg);
            // 随后继续将异常抛出
            throw $e;
        }
    }

    public static function getDataForSql($key, $warehouseId)
    {
        try {
            $query = ChannelsPriceTable::query()
                ->where([
                    'key' => $key,
                ]);

            if ($warehouseId === null) {
                $query = $query->whereNull('warehouse_id');
            } else {
                $query = $query->where('warehouse_id', $warehouseId);
            }
            /** @var ChannelsPriceTable $data */
            $data = $query->first();
            /** @phpstan-ignore-next-line */
            if (!empty($data)) {
                return $data->price_table;
            }
            /** @phpstan-ignore-next-line */
            return null;
        } catch (\Exception $e) {
            // 拿取异常信息推送飞书
            $content = '从数据库拿取价格表异常，异常信息：' . $e->getMessage() . PHP_EOL;
            $content .= 'key：' . $key . PHP_EOL;
            $content .= 'warehouse_id：' . $warehouseId . PHP_EOL;
            // 截断堆栈的前 100位
            $content .= '堆栈：' . substr($e->getTraceAsString(), 0, 100) . PHP_EOL;
            $feishuMsg = Helper::sendNorm(new ChannelsPriceTable(), $content);
            Feishu::sendNotifyText($feishuMsg);
            // 随后继续将异常抛出
            throw $e;
        }
    }

    public static function getDataForFile($priceTable)
    {
        if (empty($priceTable)) {
            return null;
        }
        // 从文件去拿取分区表
        $priceTableFilePath = config_path() . '/shipping/price_tables/' . $priceTable . '.csv';
        if (!file_exists($priceTableFilePath)) {
            return null;
        }
        return ShippingChannel::readCsv($priceTableFilePath);
    }

    public static function getData($key, $warehouseId, $priceTable)
    {
        // 这里做个判断，如果是切换为从文件获取数据，则从文件来拿取数据
        if (self::$isGetDataForFile) {
            return self::getDataForFile($priceTable);
        }
        // 做个保底机制，如果出现异常，则从最基础的文件中去拿取数据
        try {
            // 拿取数据，有缓存拿缓存，无缓存拿sqls
            return self::getDataForCache($key, $warehouseId) ?? self::getDataForSql($key, $warehouseId);
        } catch (\Exception $e) {
            return self::getDataForFile($priceTable);
        }
    }
}
// @codingStandardsIgnoreEnd
