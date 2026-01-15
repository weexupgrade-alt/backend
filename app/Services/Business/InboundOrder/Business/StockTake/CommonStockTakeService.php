<?php

namespace App\Services\Business\InboundOrder\Business\StockTake;

use App\Helper;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\Abstract\InboundOrderService;
use App\Services\Business\InboundOrder\Validator\StockTake\CommonStockTakeValidate;
use App\Services\Business\Inventory\StockTakeManager\StockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\WarehouseEntriesStockTakeManager;
use Throwable;

/**
 * 通用清点，参数传递进来之后完成清点工作
 */
class CommonStockTakeService extends InboundOrderService
{
    // 设置验证条件
    public array $rules = [
        CommonStockTakeValidate::class
    ];

    /**
     * @throws Throwable
     */
    public function stockTake()
    {
        $data = $this->data;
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
        // 参数越来越多，以后针对于个别的清点类型需要的参数，放到$params里面来进行传递
        $params = [
            'is_truck' => $data['is_truck'] ?? null,
            'is_inbound_first' => $data['is_inbound_first'] ?? null,
        ];

        try {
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
        } catch (\LogicException $e) {
            Helper::writeLog('stock-take-manager-err-log', [
                'message' => $e->getMessage(),
                'info' => $e->getTraceAsString()
            ]);
            throw $e;
        } catch (Throwable $e) {
            Helper::writeLog('stock-take-manager-err-log', [
                'message' => $e->getMessage(),
                'info' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
}
