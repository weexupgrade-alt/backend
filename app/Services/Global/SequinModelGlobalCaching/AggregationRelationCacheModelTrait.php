<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use App\Helper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redis;

trait AggregationRelationCacheModelTrait
{
    /**
     * 生成 commodity_warehouses 表对就的全局中心缓存 KEY
     * @param array $warehouseUserCommodityIds
     * @return array
     */
    public static function commodityWarehouseSequinGlobalCacheKeys(array $warehouseUserCommodityIds): array
    {
        $keys = [];
        foreach ($warehouseUserCommodityIds as $warehouseUserCommodityId) {
            $thKey = \App\Helper::REDIS_KEY_PREFIX . 'commodity_warehouses:';
            $thVal = "";
            if (
                isset($warehouseUserCommodityId['warehouse_id'])
                && isset($warehouseUserCommodityId['user_id'])
            ) {
                $thKey .= "warehouse_id-user_id-";
                $thVal .= $warehouseUserCommodityId['warehouse_id'] . '-' . $warehouseUserCommodityId['user_id'] . '-';
            } elseif (isset($warehouseUserCommodityId['warehouse_id'])) {
                $thKey .= "warehouse_id-";
                $thVal .= $warehouseUserCommodityId['warehouse_id'] . '-';
            }
            if (isset($warehouseUserCommodityId['commodity_id'])) {
                $thVal .= $warehouseUserCommodityId['commodity_id'];
                $thKey .= "commodity_id:" . $thVal;
            } elseif (isset($warehouseUserCommodityId['SKU'])) {
                $thVal .= $warehouseUserCommodityId['SKU'];
                $thKey .= "SKU:" . $thVal;
            } elseif (isset($warehouseUserCommodityId['barCode'])) {
                $thVal .= $warehouseUserCommodityId['barCode'];
                $thKey .= "barCode:" . $thVal;
            }
            $keys[] = $thKey;
        }
        return $keys;
    }

    /**
     * 生成 在途数量 对就的全局中心缓存 KEY
     * @param array $warehouseUserCommodityIds
     * @return array
     */
    public static function shippingCountWarehouseSequinGlobalCacheKeys(array $warehouseUserCommodityIds): array
    {
        $keys = [];
        foreach ($warehouseUserCommodityIds as $warehouseUserCommodityId) {
            $thKey = \App\Helper::REDIS_KEY_PREFIX . 'inbound_order_box_items:shipping_count:';
            $thVal = "";
            if (
                isset($warehouseUserCommodityId['warehouse_id']) &&
                isset($warehouseUserCommodityId['user_id'])
            ) {
                $thKey .= "warehouse_id-user_id-";
                $thVal .= $warehouseUserCommodityId['warehouse_id'] . '-' . $warehouseUserCommodityId['user_id'] . '-';
            } elseif (isset($warehouseUserCommodityId['warehouse_id'])) {
                $thKey .= "warehouse_id-";
                $thVal .= $warehouseUserCommodityId['warehouse_id'] . '-';
            }
            if (isset($warehouseUserCommodityId['commodity_id'])) {
                $thVal .= $warehouseUserCommodityId['commodity_id'];
                $thKey .= "commodity_id:" . $thVal;
            }
            $keys[] = $thKey;
        }
        return $keys;
    }

    /**
     * 生成 需求数量 对应的全局中心缓存 KEY
     * @param array $warehouseUserCommodityIds
     * @return array
     */
    public static function needCountWarehouseSequinGlobalCacheKeys(array $warehouseUserCommodityIds): array
    {
        $keys = [];
        foreach ($warehouseUserCommodityIds as $warehouseUserCommodityId) {
            $thKey = \App\Helper::REDIS_KEY_PREFIX . 'order_items:need_count:';
            $thVal = "";
            if (
                isset($warehouseUserCommodityId['warehouse_id']) &&
                isset($warehouseUserCommodityId['user_id'])
            ) {
                $thKey .= "warehouse_id-user_id-";
                $thVal .= $warehouseUserCommodityId['warehouse_id'] . '-' . $warehouseUserCommodityId['user_id'] . '-';
            } elseif (isset($warehouseUserCommodityId['warehouse_id'])) {
                $thKey .= "warehouse_id-";
                $thVal .= $warehouseUserCommodityId['warehouse_id'] . '-';
            }
            if (isset($warehouseUserCommodityId['commodity_id'])) {
                $thVal .= $warehouseUserCommodityId['commodity_id'];
                $thKey .= "commodity_id:" . $thVal;
            }
            $keys[] = $thKey;
        }
        return $keys;
    }

    public static function getSequinGlobalCacheResult(array $keys): Collection
    {
        $return = collect([]);
        try {
            $cacheResult = Redis::client()->mGet($keys);
            foreach ($cacheResult as $k => $value) {
                if (!empty($value)) {
                    //记录命中日志
                    $cacheKey = $keys[$k];
                    $log = $cacheKey . '-use_cache_result:' . var_export(config('sequin_global_cache.use_cache_result'), true);
                    Helper::writeLog('sequin_model_global_cache_keys', $log, "info", -1);
                    $return->push(collect(json_decode($value, true)));
                }
            }
        } catch (\Throwable $e) {
            $message = "getSequinGlobalCacheResult Exception message:" . $e->getMessage() . ',file:' . $e->getFile() . ",trace:" . $e->getTraceAsString();
            Helper::writeLog('tmp', $message, 'error');
            return $return;
        }
        return $return;
    }
}
