<?php

namespace App\Services\Business\InboundOrder\Business\StockTake;

use App\Exceptions\LogicException;
use App\Services\Business\InboundOrder\Abstract\InboundOrderService;
use Throwable;

class ReturnPlanStockTakeService extends InboundOrderService
{
    public array $rules = [];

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
