<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\Services\Inventory\Logger\BulkCommodityDiscardLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use Illuminate\Support\Facades\DB;
use LogicException;

class BulkDiscardManager extends InventoryManager
{
    protected $discardOrderId;
    protected $warehouseId;

    // 库存变更业务: 大宗弃置
    public function __construct(BulkCommodity $bulkCommodity, int $count, int $discardOrderId, int $warehouseId)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $count;
        $this->discardOrderId = $discardOrderId;
        $this->warehouseId = $warehouseId;
    }

    public function saveInventories()
    {
        /** @var BulkCommodity $commodity */
        $commodity = $this->inventoryable;
        $warehouseId = $this->warehouseId;
        $needCount = $this->inventoryChangeCount;
        $discardOrderId = $this->discardOrderId;

        // 扣减前总库存，出入库日志使用
        $beforeCount = $commodity->totalCountByWarehouse($warehouseId);
        // 可扣减的库存
        $totalCount = 0;
        $items = BulkWarehouseStorage::getOrderedContainers($commodity->id, $warehouseId, false);
        foreach ($items as $item) {
            $totalCount += $item->mounted_count;
        }

        if ($needCount > $totalCount) {
            throw new LogicException("商品实际库存不足");
        }

        $remainNeedCount = $needCount;

        // 按tracking items逐订单弃置
        DB::transaction(function () use ($discardOrderId, $items, $remainNeedCount, $warehouseId, $needCount, $beforeCount) {
            try {
                $containerIds = [];
                foreach ($items as $item) {
                    // 该位置扣完之后还剩下多少
                    $itemRemainCount = $item->mounted_count - $remainNeedCount;
                    $box = $item->box;
                    $containerId = $box->container_id;
                    $containerIds[] = $containerId;
                    /** @var BulkWarehouseStorage $container */
                    $container = BulkWarehouseStorage::find($containerId);
                    $commodity = $item->commodity;

                    $logMeta = [
                        'change-type' => 'discard',
                        'container_id' => $container->container_id,
                        'box_id' => $box->id,
                        'box_item_id' => $item->id,
                        'commodity_id' => $item->commodity_id,
                        'discard_id' => $discardOrderId,
                    ];

                    $logger = new BulkWarehouseInventoryLogger();
                    $logger->setBulkCommodity($commodity);
                    $logger->setMeta($logMeta);
                    $logger->setWarehouseId($warehouseId);
                    $logger->setContainerId($box->container_id);
                    $logger->setContainers($container->container_id);

                    // 满足扣减条件
                    if ($itemRemainCount >= 0) {
                        $logMeta['count'] = $remainNeedCount;
                        $logMeta['before_count'] = $item->mounted_count;
                        $logMeta['after_count'] =
                        $item->mounted_count - $remainNeedCount;
                        $logger->setDeduceQuantity($remainNeedCount);
                        $logger->setBeforeQuantity($beforeCount);
                        $logger->setMeta($logMeta);
                        $logBuilder = new BulkCommodityDiscardLogBuilder();
                        $logBuilder->setChangedLog($logger);
                        $logBuilder->saveLog();


                        $item->mounted_count -= $remainNeedCount;
                        $item->save();

                        // 当前位置扣完 要释放号码
                        if ($itemRemainCount == 0) {
                            $box->tryRelease();
                        }

                        $container->tryRelease();

                        BulkCommodityDiscardRecord::create([
                            'entry_id' => BulkCommodityDiscardRecord::createEntryId(
                                $item->commodity->user_id
                            ),
                            'user_id' => $item->commodity->user_id,
                            'barCode' => $item->commodity->barCode,
                            'warehouse_id' => $warehouseId,
                            'container' => $container->container_id,
                            'tracking' => $box->tracking_no,
                            'number' => $remainNeedCount,
                        ]);

                        break;
                    } else {
                        //扣完当前位置
                        $logMeta['count'] = $item->mounted_count;
                        $logMeta['before_count'] = $item->mounted_count;
                        $logMeta['after_count'] = 0;

                        $logger->setDeduceQuantity($item->mounted_count);
                        $logger->setBeforeQuantity($beforeCount);
                        $logger->setMeta($logMeta);
                        $logBuilder = new BulkCommodityDiscardLogBuilder();
                        $logBuilder->setChangedLog($logger);
                        $logBuilder->saveLog();

                        $beforeCount -= $item->mounted_count;
                        $item->mounted_count = 0;
                        $item->save();
                        $box->tryRelease();

                        $remainNeedCount = -$itemRemainCount;
                        $container->tryRelease();

                        BulkCommodityDiscardRecord::create([
                            'entry_id' => BulkCommodityDiscardRecord::createEntryId(
                                $item->commodity->user_id
                            ),
                            'user_id' => $item->commodity->user_id,
                            'barCode' => $item->commodity->barCode,
                            'warehouse_id' => $warehouseId,
                            'container' => $container->container_id,
                            'tracking' => $box->tracking_no,
                            'number' => $logMeta['count'],
                        ]);
                        continue;
                    }
                }

                $commodity->deduceWarehouseMountedCount($needCount, $warehouseId); /** @phpstan-ignore-line */
            } catch (\Exception $exception) {
                throw new InventoryException($exception->getMessage());
            }
        });
    }
}
