<?php

namespace App\Services\Business\InboundOrder\StockTake\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Logic\CommonLogic\CommonStockTakeLogic;
use App\Services\Business\InboundOrder\StockTake\Validator\RobotInboundStockTakeValidate;
use App\Services\Business\Inventory\StockTakeManager\RobotBulkWarehouseEntriesNonTransportStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\RobotWarehouseEntriesStockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\StockTakeManager;
use App\Services\Business\ServiceAbstract;

class RobotInboundStockTakeService extends ServiceAbstract
{
    public array $rules = [
        RobotInboundStockTakeValidate::class,
    ];

    /**
     * @throws LogicException
     * @throws \Throwable
     */
    public function run(): mixed
    {
        $data = $this->data;
        $sourceType = $data['source_type'];
        if (
            !in_array(
                $sourceType,
                [
                    InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                    InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT
                ]
            )
        ) {
            throw new LogicException(Helper::trans('robot-putaway-jobs.warehouse-entry-stocktake.invalid-source-type'));
        }

        $data['isRobotJob'] = true;
        $data['toteId'] = $data['tote_id'];
        return CommonStockTakeLogic::stockTake($data);
    }
}
