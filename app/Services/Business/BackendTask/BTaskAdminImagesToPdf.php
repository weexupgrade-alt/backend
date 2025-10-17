<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

class BTaskAdminImagesToPdf extends BackendTaskService
{
    public const TYPE = 'images_to_pdf';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 10; //并发任务数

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
