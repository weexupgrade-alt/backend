<?php

namespace App\Services\Inventory\StorageManager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\Warehouse;
use App\WarehousesStorage;

class StorageManager
{
    /**
     * 根据商品id获取对应储位信息
     * @param int $commodityId 商品id
     * @param int $warehouseId 仓库id
     * @return array 返回的信息格式要包含： 是否占用的有储位， 每个占用储位的具体信息
     * @throws LogicException
     */
    public function getCommodityStorageInfo(int $commodityId, int $warehouseId): array
    {
        $returnData = [
            'status' => WarehousesStorage::AVAILABLE_STATUS_NOT_OCCUPY, // 默认未占据
            'storageInfo' => [], // 储位具体信息
            'count' => 0,  // 总占据的数量
        ];
        // 根据商品id 去查询储位
        $warehouseStorage = WarehousesStorage::query()
            ->where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->get();
        foreach ($warehouseStorage as $storage) {
            $returnData['storageInfo'][] = $storage;
            $returnData['count'] += $storage->total_mounted_count; // 记录每个储位的所有批次现在已占用的数量
        }
        if (count($warehouseStorage) > 0) {
            $returnData['status'] = WarehousesStorage::AVAILABLE_STATUS_OCCUPY;
        }

        // 对于储位具体信息进行一个排序, 方便去拿的时候，从前到后拿到正序排序的储位。
        $collection = collect($returnData['storageInfo']);
        $returnData['storageInfo'] = $collection->sortBy('id')->values()->all();
        return $returnData;
    }

    /**
     * 根据储位id获取对应储位信息
     * @param int $storageId
     * @return void
     */
    public function getStorageInfo(int $storageId)
    {

    }

    /**
     * 获取一个未占用的新的储位
     * @param int $warehouseId
     * @param string $warehouseArea
     * @param array $excludeIds 此数组中的id 去除不用
     * @return mixed
     */
    public function getNewStorage(int $warehouseId, string $warehouseArea, array $excludeIds = [])
    {
        Helper::writeLog('zpc-test', json_encode($excludeIds));
        // 按正序排列，查找出来一个未占用的储位
        $container = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', $warehouseArea)
            ->whereNotIn('id', $excludeIds)
            ->orderBy('id', 'asc')
            ->first();
        return $container;
    }
}
