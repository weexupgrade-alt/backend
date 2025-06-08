<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return;

use App\Helper;
use App\ReturnPlanEntry;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class ReturnPlanEntryExcelReader extends BackendTaskService
{
    public const TYPE = 'return_plan_entry_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = ReturnPlanEntry::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    // @codingStandardsIgnoreLine
    public static string $name = '退仓计划批量导入'; //并发任务数
    public static function getName(): string
    {
        return Helper::trans('backend-task.return-plan-entry-excel-reader.name');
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
