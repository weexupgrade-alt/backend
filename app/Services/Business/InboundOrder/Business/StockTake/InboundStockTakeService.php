<?php

namespace App\Services\Business\InboundOrder\Business\StockTake;

use App\Exceptions\LogicException;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\Validator\StockTake\InboundStockTakeValidate;
use App\Services\Business\ServiceAbstract;
use Throwable;

/**
 * 非转运入库单清点
 */
class InboundStockTakeService extends ServiceAbstract
{
    public array $rules = [
        InboundStockTakeValidate::class,
    ];

    /**
     * @throws Throwable
     * @throws LogicException
     */
    public function run(): InboundOrderStocktake
    {
        $data = $this->data;
        // 整理非转运入库单清点数据，准备进行清点
        $service = new CommonStockTakeService($data);
        return $service->run();
    }
}
