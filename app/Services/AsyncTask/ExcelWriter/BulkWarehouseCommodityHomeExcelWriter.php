<?php

namespace App\Services\AsyncTask\ExcelWriter;

use App\ReturnOrder;
use App\Services\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class BulkWarehouseCommodityHomeExcelWriter extends BackendTaskService
{
    public const TYPE = 'bulk_warehouse_commodity_home_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = ReturnOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '大宗库存导出';

    public static function validTargetsQuery(Builder $query)
    {
        //unused
    }

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target): int
    {
        return 0;
    }
}
