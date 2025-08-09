<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Collection;

trait CommodityWarehouseGlobalCacheTrait
{
    use AggregationRelationCacheModelTrait;

    public static function totalMountedSortingCountCompare(array $warehouseUserCommodityIds, Collection $modelResultCollection, $isFeishu = false)
    {
        try {
            //先从缓存中获取数据
            $cacheResult = self::getSequinGlobalCacheResult(self::commodityWarehouseSequinGlobalCacheKeys($warehouseUserCommodityIds));
            $cacheResultKeys = $cacheResult->mapWithKeys(function ($item) {
                $item = (object)$item->toArray();
                return [$item->warehouse_id . '-' . $item->commodity_id => $item];
            });
            $checkResult = collect([]);
            //遍历数据
            $modelResultCollection->map(function ($model) use ($cacheResultKeys, $checkResult) {
                $cacheKey = $model->warehouse_id . '-' . $model->commodity_id;
                if ($cacheResultKeys->has($cacheKey)) {
                    $cacheResultItem = $cacheResultKeys[$cacheKey];
                    //对比total_mounted_count
                    if ($model->total_mounted_count != $cacheResultItem->total_mounted_count) {
                        $checkResult->push(collect([
                            'cache' => $cacheResultItem,
                            'db' => (object)$model->toArray(),
                            'check_field' => 'total_mounted_count',
                        ]));
                    }

                    //对比sorting_count
                    if ($model->sorting_count != $cacheResultItem->sorting_count) {
                        $checkResult->push(collect([
                            'cache' => $cacheResultItem,
                            'db' => (object)$model->toArray(),
                            'check_field' => 'sorting_count',
                        ]));
                    }
                }
            });
            // @codingStandardsIgnoreStart
            //对异常数据进行飞书告警
            if ($checkResult->isNotEmpty()) {
                $title = "【检测到缓存数据与数据库数据不一致，请检查】" . PHP_EOL;
                $sendMessage = $title;
                $sendMessage .= "异常原因：commodity_warehouses 数据不一致" . PHP_EOL;
                foreach ($checkResult as $item) {
                    $item = (object)$item->toArray();
                    $checkField = $item->check_field;
                    $sendMessage .= "---------------------------" . PHP_EOL;
                    $sendMessage .= "不一致字段：{$checkField}" . PHP_EOL;
                    $sendMessage .= "仓库-产品SKU：{$item->db->warehouse_id} - {$item->db->commodity_id}" . PHP_EOL;
                    $sendMessage .= "cache ：{$item->cache->$checkField}" . PHP_EOL;
                    $sendMessage .= "db ：{$item->db->$checkField}" . PHP_EOL;
                }
                if ($isFeishu) {
                    Feishu::sendNotifyText($sendMessage, Feishu::LEVEL_WARN, []);
                }
                $message = "{$sendMessage} result:" . $checkResult->toJson();
                Helper::writeLog('sequin_model_global_cache', $message, "error", -1);
            }
            // @codingStandardsIgnoreEnd
        } catch (\Throwable $e) {
            $message = " 全局缓存中心:totalMountedSortingCountCompare 执行 Exception message:" .  $e->getMessage() . ',file:' . $e->getFile() . ",trace:" . $e->getTraceAsString();
            Helper::writeLog('tmp', $message, 'error');
            Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR, []);
        }
    }
}
