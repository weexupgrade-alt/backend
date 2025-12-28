<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Financial;

use App\AdminUser;
use App\Helper;
use App\Models\FinancialTransaction;
use App\Services\Business\BackendTask\BackendTaskService;
use Illuminate\Database\Eloquent\Builder;

class FinancialTransactionsExcelWriter extends BackendTaskService
{
    public const TYPE = 'financial_transactions_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = FinancialTransaction::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = 'host 财务操作记录导出';// @codingStandardsIgnoreLine
    public static function getName(): string
    {
        return Helper::trans('backend-task.financial-transactions-excel-writer.name');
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
