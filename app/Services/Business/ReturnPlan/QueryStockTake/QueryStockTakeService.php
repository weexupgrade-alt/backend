<?php

namespace App\Services\Business\ReturnPlan\QueryStockTake;

use App\Services\Business\ReturnPlan\QueryStockTake\Logic\QueryStockTakeLogic;

class QueryStockTakeService
{
    public static array $serviceMap = [
        'mix' => QueryStockTakeLogic::class, // 查询头程/退仓订单需要清点的数据
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
