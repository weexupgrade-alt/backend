<?php

namespace App\Services\Business\ReturnOrder\QueryStockTake;

use App\Services\Business\ReturnOrder\QueryStockTake\Logic\ReturnOrderQueryStockTakeLogic;

class ReturnOrderQueryStockTakeService
{
    public static array $serviceMap = [
        'return_order_query_stock_take' => ReturnOrderQueryStockTakeLogic::class, // 查询退件订单需要清点的数据
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
