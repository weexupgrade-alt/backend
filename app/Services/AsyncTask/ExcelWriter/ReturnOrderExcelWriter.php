<?php

namespace App\Services\AsyncTask\ExcelWriter;

use App\AdminUser;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\BackendTask\BackendTaskService;
use Illuminate\Database\Eloquent\Builder;

class ReturnOrderExcelWriter extends BackendTaskService
{
    public const TYPE = 'return_order_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = ReturnOrder::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = 'host 退件订单导出';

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
