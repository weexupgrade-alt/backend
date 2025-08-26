<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * @deprecated
 */
class BTaskAdminBulkOutboundOrderPrintLabels extends BackendTaskService
{
    public const TYPE = 'admin_bulk_outbound_order_print_labels';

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
        Helper::deprecatedLog("BTaskAdminBulkOutboundOrderPrintLabels");
        return 0;
    }
}
