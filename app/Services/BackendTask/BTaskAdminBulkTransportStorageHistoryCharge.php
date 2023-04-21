<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Database\Eloquent\Builder;

class BTaskAdminBulkTransportStorageHistoryCharge extends BackendTaskService
{
    public const TYPE = 'admin_bulk_transport_storage_history_charge';

    protected static $type = self::TYPE;

    protected static $targetType = BulkOutboundOrder::class;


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
        return 0;
    }
}
