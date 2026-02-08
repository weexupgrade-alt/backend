<?php

namespace App\Services\Business\InboundOrder\StockTake\Logic\CommonLogic;

use App\Helper;
use App\InboundOrderStocktake;
use App\Services\Business\Inventory\StockTakeManager\RobotBulkWarehouseEntriesNonTransportStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\RobotWarehouseEntriesStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\StockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\WarehouseEntriesStockTakeManager;
use Throwable;

/**
 * 通用清点，参数传递进来之后完成清点工作
 */
class CommonStockTakeLogic
{
    /**
     * @throws Throwable
     */
    public static function stockTake($data): InboundOrderStocktake|null
    {
        $commodities = $data['commodities'] ?? null;
        $boxes = $data['boxes'] ?? null;
        $sourceId = $data['source_id'] ?? null;
        $sourceType = $data['source_type'] ?? null;
        $containerStandard = $data['container_standard'] ?? null;
        $hasLiveUnloadingCharge = $data['has_live_unloading_charge'] ?? null;
        $tracking = $data['tracking'] ?? null;
        $loadType = $data['loadType'] ?? null; // 整柜装载类型
        // 机器人清点任务部分在机器人上架中处理，此处为人工（非机器人）清点部分
        $isRobotJob = $data['isRobotJob'] ?? false;
        // 机器人部分参数
        $toteId = $data['toteId'] ?? null;
        // 参数越来越多，以后针对于个别的清点类型需要的参数，放到$params里面来进行传递
        $params = [
            'is_truck' => $data['is_truck'] ?? null,
            'is_inbound_first' => $data['is_inbound_first'] ?? null,
            'arrivedTruckCount' => $data['arrivedTruckCount'] ?? null,
        ];

        try {
            // 如果是机器人清点， 则使用机器人的清点manager
            if ($isRobotJob == true) {
                /** @var StockTakeManager $managerClass */
                $managerClass = InboundOrderStocktake::getRobotStockTakeManager($sourceType);
                /** @var RobotWarehouseEntriesStockTakeManager|RobotBulkWarehouseEntriesNonTransportStockTakeManager $manager */
                $manager = new $managerClass(
                    $commodities,
                    $sourceType,
                    $sourceId,
                    $toteId,
                    $containerStandard,
                    $hasLiveUnloadingCharge,
                    $loadType
                );
                // 存储数据
                return $manager->stockTake();
            }
            // 机器人之外的清点
            /** @var StockTakeManager $managerClass */
            $managerClass = InboundOrderStocktake::getStockTakeManager($sourceType);
            /** @var WarehouseEntriesStockTakeManager $manager */
            $manager = new $managerClass(
                $commodities,
                $sourceType,
                $sourceId,
                $containerStandard,
                $hasLiveUnloadingCharge,
                $isRobotJob,
                $boxes,
                $tracking,
                $params,
                $loadType
            );
            return $manager->stockTake();
        } catch (Throwable $e) {
            Helper::writeLog('stock-take-manager-err-log', [
                'message' => $e->getMessage(),
                'info' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
}
