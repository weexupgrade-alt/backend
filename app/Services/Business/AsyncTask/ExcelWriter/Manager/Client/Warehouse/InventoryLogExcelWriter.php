<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse;

use App\Helper;
use App\InventoryLog;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class InventoryLogExcelWriter extends BackendTaskService
{
    public const TYPE = 'inventory_log_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = InventoryLog::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '出入库存记录导出';
    public static function getName(): string
    {
        return Helper::trans('backend-task.inventory-log-excel-writer.name');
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
