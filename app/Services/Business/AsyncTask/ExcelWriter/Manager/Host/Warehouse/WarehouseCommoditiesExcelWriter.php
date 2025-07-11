<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Warehouse;

use App\AdminUser;
use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Warehouse;
use Illuminate\Database\Eloquent\Builder;

class WarehouseCommoditiesExcelWriter extends BackendTaskService
{
    public const TYPE = 'warehouse_commodities_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = Warehouse::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = 'host 库存查询导出';
    public static function getName(): string
    {
        return Helper::trans('backend-task.warehouse-commodities-excel-writer.name');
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
