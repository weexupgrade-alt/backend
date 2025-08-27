<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction;

use App\Helper;
use App\Models\FinancialTransaction;
use App\Services\Business\BackendTask\BackendTaskService;
use App\AdminUser;
use Illuminate\Database\Eloquent\Builder;

class SpecialRefundExcelReader extends BackendTaskService
{
    public const TYPE = 'financial_transaction_special_refund_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = FinancialTransaction::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    // @codingStandardsIgnoreLine
    public static string $name = '批量特殊返款导入'; //并发任务数
    public static function getName(): string
    {
        return Helper::trans('backend-task.financial-transaction-special-refund-excel-reader.name');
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
