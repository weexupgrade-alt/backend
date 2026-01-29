<?php

namespace App\Services\Business\Charge\Cache;

use App\ChannelsConfig;
use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Exception;
use Illuminate\Support\Facades\Redis;

// @codingStandardsIgnoreStart
class OutboundOrderPriceTableCacheService
{

    protected $cacheKey = null;

    public function getCachedPriceTable($id): array|null
    {
        try {
            // 获得订单缓存的 key
            if (!$this->cacheKey) {
                $cacheKey = $this->buildCacheKey($id);
                $this->cacheKey = $cacheKey;
            } else {
                $cacheKey = $this->cacheKey;
            }

            if (!$cacheKey) {
                return null;
            }

            $cachedData = Redis::get($cacheKey);

            if ($cachedData) {
                return json_decode($cachedData, true);
            }

            return null;
        } catch (Exception $e) {
            $message = "获取缓存价格表失败: " . $e->getMessage() . ", id: {$id}";
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            Helper::writeLog("outbound_price_table_cache", $message);
            return null;
        }
    }


    /**
     * @param $id
     * @param array $priceTable
     * @return void
     * 缓存一个订单的 price_table
     */
    public function cachePriceTable($id, array $priceTable): void
    {
        try {
            $cacheKey = $this->buildCacheKey($id);

            if (!$cacheKey) {
                return;
            }

            $ttl = config('cache.outbound_order_cache.ttl', 600);

            Redis::setex($cacheKey, $ttl, json_encode($priceTable));
        } catch (Exception $e) {
            $message = "缓存价格表失败: " . $e->getMessage() . ", id: {$id}";
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            Helper::writeLog("outbound_price_table_cache", $message);
        }
    }

    /**
     * 获得一个订单的 price_table 的缓存 key
     * @param $id
     * @return string|null
     */
    public function buildCacheKey($id): string|null
    {
        try {
            $aggregateVersion = $this->calculateVersion($id);

            if (!$aggregateVersion) {
                return null;
            }

            $keyTemplate = config('cache.outbound_order_cache.keys.price_table_cache');
            return str_replace('{aggregateVersion}', $aggregateVersion, $keyTemplate);
        } catch (Exception $e) {
            $message = "构建缓存Key失败: " . $e->getMessage() . ", id: {$id}";
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            Helper::writeLog("outbound_price_table_cache", $message);
            return null;
        }
    }

    public function calculateVersion($id): string|null
    {
        try {
            $baseVersion = $this->getBaseVersion($id);
            $relatedVersions = $this->getRelatedVersions($id);
            $globalVersion = $this->getGlobalVersion();

            Helper::writeLog("outbound_price_table_cache", [
                'baseVersion' => $baseVersion,
                'relatedVersions' => $relatedVersions,
                'globalVersion' => $globalVersion,
                'id' => $id,
            ]);

            if (!$baseVersion || empty($relatedVersions) || !$globalVersion) {
                return null;
            }

            $finalString = $baseVersion . $relatedVersions . $globalVersion . config('cache.outbound_order_cache.version');
            return hash('sha256', $finalString);
        } catch (Exception $e) {
            $message = "计算聚合版本号失败: " . $e->getMessage() . ", id: {$id}";
            Helper::writeLog("outbound_price_table_cache", $message);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            return null;
        }
    }

    public function getBaseVersion($id): string|null
    {
        try {
            $keyTemplate = config('cache.outbound_order_cache.keys.base_version');
            $key = str_replace('{id}', $id, $keyTemplate);
            $version = Redis::get($key);
            if (!$version) {
                $version = date("Y") . "_base_$id";
            }
            Helper::writeLog('outbound_price_table_cache', "base_version_key: {$key}");
            return $version;
        } catch (Exception $e) {
            $message = "获取基础版本号失败: " . $e->getMessage() . ", id: {$id}";
            Helper::writeLog("outbound_price_table_cache", $message);
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            return null;
        }
    }

    /**
     * 获得所有出库单关联数据
     * @param $id
     * @return string
     */
    public function getRelatedVersions($id): string|null
    {
        try {
            $relatedKeyTemplate = config('cache.outbound_order_cache.keys.outbound_order_relateds');
            $relatedKey = str_replace('{id}', $id, $relatedKeyTemplate);
            $relatedData = Redis::get($relatedKey);

            if (!$relatedData) {
                return null;
            }

            // 这里拿到了出库单所有关联的数据
            $relatedList = json_decode($relatedData, true);
            if (!is_array($relatedList)) {
                return null;
            }

            $versions = [];
            $versionKeyTemplate = config('cache.outbound_order_cache.keys.related_version');


            foreach ($relatedList as $table => $relatedIds) {
                foreach ($relatedIds as $relatedId) {
                    switch ($table) {
                        case 'warehouses':
                        case 'commodities':
                        case 'packing_materials':
                        case 'users':
                            $versionKey = str_replace(['{table}', '{id}'], [$table, $relatedId], $versionKeyTemplate);
                            Helper::writeLog('outbound_price_table_cache', "{$table}_version_key: {$versionKey}");
                            $version = Redis::get($versionKey);
                            if (!$version) {
                                $version = date("Y") . "_{$table}_$relatedId";
                            }
                            $versions[] = $version;
                            break;
                        case 'channels_config':
                            // 如果是渠道，这里存放的是 key ， 需要先查出 id
                            $channelConfig = ChannelsConfig::where('key', $relatedId)->first();
                            if ($channelConfig) {
                                $versionKey = str_replace(['{table}', '{id}'], [$table, $channelConfig->id], $versionKeyTemplate);
                                $version = Redis::get($versionKey);
                                // dd($versionKey, $version);
                                if (!$version) {
                                    $version = date("Y") . "_{$table}_" . $channelConfig->id;
                                }
                                $versions[] = $version;
                            }
                        default:
                            // 其他表不处理
                            break;
                    }
                }
            }
            return hash('sha256', implode("", $versions));
        } catch (Exception $e) {
            $message = "获取关联版本号失败: " . $e->getMessage() . ", id: {$id}";
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            Helper::writeLog("outbound_price_table_cache", $message);
            return null;
        }
    }

    /**
     * 获得全局数据版本号：价格表、全局配置 等
     * @return string|null
     */
    public function getGlobalVersion(): string|null
    {
        try {
            $key = config('cache.outbound_order_cache.keys.global_version');
            Helper::writeLog('outbound_price_table_cache', "global_version_key: {$key}");
            return Redis::get($key);
        } catch (Exception $e) {
            $message = "获取全局版本号失败: " . $e->getMessage();
            Feishu::sendNotifyText($message, Feishu::LEVEL_WARN);
            Helper::writeLog("outbound_price_table_cache", $message);
            return null;
        }
    }
}

// @codingStandardsIgnoreEnd
