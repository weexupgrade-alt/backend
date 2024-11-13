<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehousesPutStorageBatch;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\Inventory\BulkWarehouseManager;
use App\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @deprecated 大宗小包合并废弃大宗大宗零星上架的Manager，全部使用ScatteredShelvesManager
 */
class BulkScatteredPutAwayManager extends InventoryManager
{
    // 库存变更业务: 大宗零星上架「指定储位、不定指定储位」、大宗零星下架「指定储位」
    public function __construct(BulkCommodity $commodity)
    {
        Helper::deprecatedLog('BulkScatteredPutAwayManager');
        $this->inventoryable = $commodity;
        $this->inventoryChangeCount = $commodity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new BulkWarehouseManager();
        $sourceId = isset($this->externalData['commodity_id']) ? $this->externalData['commodity_id'] : null;
        $storageBatch = $this->externalData['storageBatch'];
        $now = $this->externalData['now'];
        $containerType = $this->externalData['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;
        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            $this->getMeta(),
            null,
            $sourceId,
            $this->getContainerId(),
            $this->getStorageArea(),
            $this->getMaxcount(),
            $storageBatch,
            $now,
            $containerType
        );

        return $this->result;
    }

    /**
     * 零星上架
     * @param array $shelvesData 上架参数
     * @param int $warehouseId 仓库ID
     * @return array
     */
    public static function putAway($shelvesData, $warehouseId)
    {
        $res = [];
        /** @var string $now */
        $now = Carbon::now();
        DB::transaction(function () use ($shelvesData, $warehouseId, &$res, $now) {

            // 零星上下架 每次都是上架一个商品，这里从传入数据中拿到商品信息
            $commodityId = collect($shelvesData)->pluck('commodity_id')->unique()->toArray()[0];
            // 检测要上架的产品是否是锁定的产品
            CommodityMergeBuCreatedObserver::isCommodityExits($commodityId);
            /** @var BulkCommodity|null $commodity */
            $commodity = BulkCommodity::query()
                ->find($commodityId);
            if (!isset($commodity)) {
                throw new LogicException($commodityId . '，商品不存在');
            }

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new BulkWarehousesPutStorageBatch();
            $storageBatch->user_id = $commodity->user_id;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
            $storageBatch->source_id = $commodity->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            foreach ($shelvesData as $data) {
                $storageArea = $data['storage_area'];
                $maxcount = $data['maxcount'];
                $containerId = $data['container_id'];
                $commodityId = $data['commodity_id'];

                /** @var BulkCommodity|null $commodity */
                $commodity = BulkCommodity::query()
                    ->find($commodityId);
                if (!isset($commodity)) {
                    throw new LogicException($commodityId . '，商品不存在');
                }

                $commodity->transferCount = $data['count'];

                // 库存变更
                /** @var WarehouseEntryManager $manager */
                $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY);
                $manager->setExternalData(
                    array_merge(
                        $data,
                        [
                            'warehouse_id' => $warehouseId,
                            'commodity_id' => $commodityId,
                            'storageBatch' => $storageBatch,
                            'now' => $now,
                        ]
                    )
                );
                $manager->setMeta($commodityId);
                $manager->setStorageArea($storageArea); // 设置区域
                $manager->setMaxcount($maxcount);  // 最大发货数量
                $manager->setContainerId($containerId);  // 储位编号
                $manager->doInventory();
                $res[$commodityId] = $manager->result;
            }
        });
        return $res;
    }
}
