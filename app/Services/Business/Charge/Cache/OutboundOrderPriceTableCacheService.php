<?php

namespace App\Services\Business\Charge\Cache;

use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Exception;
use Illuminate\Support\Facades\Redis;

// @codingStandardsIgnoreStart
class OutboundOrderPriceTableCacheService
{
    public function getCachedPriceTable($id): array|null
    {
        try {
            // 获得订单缓存的 key
            $cacheKey = $this->buildCacheKey($id);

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

            $finalString = $baseVersion . $relatedVersions . $globalVersion;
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

            return Redis::get($key);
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
            /**
             * @var Redis $pipeline
             */
            $pipeline = Redis::pipeline();
            $versionKeyTemplate = config('cache.outbound_order_cache.keys.related_version');

            foreach ($relatedList as $item) {
                foreach ($item as $table => $ids) {
                    foreach ($ids as $id) {
                        $versionKey = str_replace(['{table}', '{id}'], [$table, $id], $versionKeyTemplate);
                        Helper::writeLog("outbound_price_table_cache", "{$table} - {$id}: {$versionKey}");
                        /** @psalm-suppress all */
                        $pipeline->get($versionKey);
                    }
                }
            }

            /** @psalm-suppress all */
            $results = $pipeline->execute();   /** @phpstan-ignore-line */

            foreach ($results as $result) {
                if ($result) {
                    $versions[] = $result;
                }
            }
            // 把所有关联数据版本号 拼接起来，得到关联数据版本号：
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
