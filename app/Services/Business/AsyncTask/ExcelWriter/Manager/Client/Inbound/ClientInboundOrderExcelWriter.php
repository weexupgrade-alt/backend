<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class ClientInboundOrderExcelWriter extends BackendTaskService
{
    public const TYPE = 'client_inbound_order_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = InboundOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '入库单导出';
    public static function getName(): string
    {
        return Helper::trans('backend-task.client-inbound-order-excel-writer.name');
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
