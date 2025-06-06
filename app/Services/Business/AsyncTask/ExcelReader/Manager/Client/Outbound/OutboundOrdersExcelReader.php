<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound;

use App\Helper;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class OutboundOrdersExcelReader extends BackendTaskService
{
    public const TYPE = 'outbound_orders_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    // @codingStandardsIgnoreLine
    public static string $name = '出库订单导入'; //并发任务数
    public static function getName(): string
    {
        return Helper::trans('backend-task.outbound-orders-excel-reader.name');
    }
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
        return 1;
    }
}
