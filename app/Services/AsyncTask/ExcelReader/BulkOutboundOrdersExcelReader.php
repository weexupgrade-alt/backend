<?php

namespace App\Services\AsyncTask\ExcelReader;

use App\BulkOutboundOrder;
use App\Helper;
use App\Services\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * @deprecated 未有引用到，观察一段时间后删除
 */
class BulkOutboundOrdersExcelReader extends BackendTaskService
{
    public const TYPE = 'bulk_outbound_orders_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = BulkOutboundOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '大宗出库订单导入';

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
        Helper::deprecatedLog('BulkOutboundOrdersExcelReader');
        return 1;
    }
}
