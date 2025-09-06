<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 *@deprecated
 * 大宗拣货出库批次打印标签
 */
class BTaskAdminBatchOutboundOrderBulkPrintLabels extends BackendTaskService
{
    public const TYPE = 'admin_batch_outbound_order_bulk_print_labels';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 5; //并发任务数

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
        Helper::deprecatedLog("BTaskAdminBatchOutboundOrderBulkPrintLabels");
        return 0;
    }
}
