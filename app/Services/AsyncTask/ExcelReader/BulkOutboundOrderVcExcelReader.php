<?php

namespace App\Services\AsyncTask\ExcelReader;

use App\BulkOutboundOrder;
use App\Services\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * @deprecated vc订单已经废弃，无法再创建
 */
class BulkOutboundOrderVcExcelReader extends BackendTaskService
{
    public const TYPE = 'bulk_outbound_order_vc_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = BulkOutboundOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '平台自提（直连）订单导入';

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
