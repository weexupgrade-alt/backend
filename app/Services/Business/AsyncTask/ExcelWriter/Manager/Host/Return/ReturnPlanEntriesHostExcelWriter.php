<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return;

use App\AdminUser;
use App\Helper;
use App\ReturnPlanEntry;
use App\Services\Business\BackendTask\BackendTaskService;
use Illuminate\Database\Eloquent\Builder;

/**
 * host 端： 大宗退仓计划导出
 */
class ReturnPlanEntriesHostExcelWriter extends BackendTaskService
{
    public const TYPE = 'return_plan_entries_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = ReturnPlanEntry::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = 'host 退仓计划导出'; //并发任务数
    public static function getName(): string
    {
        return Helper::trans('backend-task.return-plan-entries-host-excel-writer.name');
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
