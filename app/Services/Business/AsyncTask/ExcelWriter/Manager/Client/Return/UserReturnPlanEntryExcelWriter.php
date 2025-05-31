<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return;

use App\Helper;
use App\ReturnOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class UserReturnPlanEntryExcelWriter extends BackendTaskService
{
    public const TYPE = 'user_return_plan_entry_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = ReturnOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '我的退仓计划';
    public static function getName(): string
    {
        return Helper::trans('return-plan-entries.my-return-plan-orders');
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
