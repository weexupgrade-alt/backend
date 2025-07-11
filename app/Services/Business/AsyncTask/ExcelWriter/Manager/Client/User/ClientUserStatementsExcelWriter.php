<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\User;

use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class ClientUserStatementsExcelWriter extends BackendTaskService
{
    public const TYPE = 'client_user_statements_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = User::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '金额流水导出'; //并发任务数
    public static function getName(): string
    {
        return Helper::trans('backend-task.client-user-statements-excel-writer.name');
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
