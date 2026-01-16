<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\ChargeOrder;

use App\Helper;
use App\ChargeOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class ChargeOrderClientExcelWriter extends BackendTaskService
{
    public const TYPE = 'charge_order_client_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = ChargeOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '退件订单导出';// @codingStandardsIgnoreLine
    public static function getName(): string
    {
        return Helper::trans('backend-task.charge-order-client-excel-writer.name');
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
        return 0;
    }
}
