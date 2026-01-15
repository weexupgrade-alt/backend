<?php

namespace App\Services\Business\InboundOrder\Business\StockTake;

use App\Exceptions\LogicException;
use App\Services\Business\InboundOrder\Abstract\InboundOrderService;
use App\Services\Business\InboundOrder\Validator\StockTake\ReturnOrderStockTakeValidate;
use Throwable;

class ReturnOrderStockTakeService extends InboundOrderService
{
    public array $rules = [
        ReturnOrderStockTakeValidate::class
    ];

    /**
     * @throws Throwable
     * @throws LogicException
     */
    public function stockTake()
    {
        $data = $this->data;
        // 整理非转运入库单清点数据，准备进行清点
        $service = new CommonStockTakeService($data);
        return $service->stockTake();
    }
}
