<?php

namespace App\Services\Inventory\StorageManager;

use App\Exceptions\LogicException;
use App\Helper;
use App\WarehousesStorage;
use Illuminate\Support\Facades\Cache;

class StorageManager
{
    public const PUT_AWAY_LOCK = "LOCK_COMMODITY_PUT_AWAY_WAREHOUSE_ID_%s_STORAGE_NUMBER_%s";

    // 关于上架的参数验证
    public static function validateShelvesArray()
    {
        return [
            'shelves_data.*.commodity_id' => [
                'required',
            ],
            'shelves_data.*.count' => [
                'required',
                'numeric',
                'min:1',
            ],
            'shelves_data.*.storage_area' => [
                'required',
            ],
            'shelves_data.*.maxcount' => [
                'required',
                'numeric',
                'min:1',
            ],
            'shelves_data.*.container_id' => [
                'required'
            ],
        ];
    }

    /**
     * 以下几个函数保证执行上架操作的时候同一个储位不能并发修改，防止意外产生
     */
    /**
     * 当前准备上架的储位是否被锁
     * @param array $storageNumberList
     * @param int $warehouseId
     * @throws LogicException
     */
    public function batchStorageIsLock(array $storageNumberList, int $warehouseId)
    {
        foreach ($storageNumberList as $storageNumber) {
            if (empty($storageNumber)) {
                Helper::writeLog('put-away-lock-error', '头程被锁，但是储位id为空:' . json_encode($storageNumberList));
                continue;
            }
            $lockStr = sprintf(self::PUT_AWAY_LOCK, $warehouseId, $storageNumber);
            $lock = Cache::get($lockStr);
            if ($lock) {
                return [true, '储位编号：' . $storageNumber . '，其他管理员正在执行上架操作，请稍后重试'];
            }
        }
        return [false, ''];
    }

    public function batchStorageLock(array $storageNumberList, int $warehouseId): void
    {
        foreach ($storageNumberList as $storageNumber) {
            $lockStr = sprintf(self::PUT_AWAY_LOCK, $warehouseId, $storageNumber);
            Cache::put($lockStr, 1);
        }
    }

    public function batchStorageDeleteLock(array $storageNumberList, int $warehouseId): void
    {
        foreach ($storageNumberList as $storageNumber) {
            $lockStr = sprintf(self::PUT_AWAY_LOCK, $warehouseId, $storageNumber);
            Cache::forget($lockStr);
        }
    }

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
     * @param int $containerId
     * @param int $warehouseId
     */
    public function getStorageInfo(int $containerId, string $storageArea, int $warehouseId)
    {
        return WarehousesStorage::query()
            ->where('container_id', $containerId)
            ->where('storage_area', $storageArea)
            ->where('warehouse_id', $warehouseId)
            ->first();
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
        // 按正序排列，查找出来一个未占用的储位
        $container = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', $warehouseArea)
            ->whereNotIn('id', $excludeIds)
            ->orderBy('container_id', 'asc')
            ->first();
        return $container;
    }
}
