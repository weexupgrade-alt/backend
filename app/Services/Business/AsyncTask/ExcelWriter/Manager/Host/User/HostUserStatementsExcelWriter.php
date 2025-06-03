<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\User;

use App\AdminUser;
use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use Illuminate\Database\Eloquent\Builder;

class HostUserStatementsExcelWriter extends BackendTaskService
{
    public const TYPE = 'host_user_statements_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = AdminUser::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = 'host 金额流水导出'; //并发任务数
    public static function getName(): string
    {
        return Helper::trans('backend-task.host-user-statements-excel-writer.name');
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
