<?php

namespace App\Services\Business\InboundOrder\StockTake\Logic;

use App\Exceptions\LogicException;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Logic\CommonLogic\CommonStockTakeLogic;
use App\Services\Business\InboundOrder\StockTake\Validator\InboundTransportStockTakeValidate;
use App\Services\Business\ServiceAbstract;
use Throwable;

class InboundTransportStockTakeService extends ServiceAbstract
{
    public array $rules = [
        InboundTransportStockTakeValidate::class
    ];

    /**
     * @throws Throwable
     * @throws LogicException
     */
    public function run(): InboundOrderStocktake|null
    {
        $data = $this->data;
        $data['isRobotJob'] = false;
        // 整理非转运入库单清点数据，准备进行清点
        return CommonStockTakeLogic::stockTake($data);
    }
}
