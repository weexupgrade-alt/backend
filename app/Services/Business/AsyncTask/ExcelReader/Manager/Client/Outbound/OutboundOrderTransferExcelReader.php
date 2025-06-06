<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound;

use App\BulkOutboundOrder;
use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class OutboundOrderTransferExcelReader extends BackendTaskService
{
    public const TYPE = 'outbound_order_transfer_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = BulkOutboundOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    // @codingStandardsIgnoreLine
    public static string $name = '批量中转订单导入';
    public static function getName(): string
    {
        return Helper::trans('backend-task.outbound-order-transfer-excel-reader.name');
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
