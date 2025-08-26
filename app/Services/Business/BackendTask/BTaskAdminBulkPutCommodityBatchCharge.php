<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * @deprecated
 */
class BTaskAdminBulkPutCommodityBatchCharge extends BackendTaskService
{
    public const TYPE = 'admin_bulk_put_commodity_batch_charge';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'charge';
    public static function validTargetsQuery(Builder $query)
    {
    }

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target): int
    {
        Helper::deprecatedLog("BTaskAdminBulkPutCommodityBatchCharge");
        return 0;
    }
}
