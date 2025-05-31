<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse;

use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use App\Warehouse;
use Illuminate\Database\Eloquent\Builder;

class WarehouseCommoditiesClientExcelWriter extends BackendTaskService
{
    public const TYPE = 'warehouse_commodities_client_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = Warehouse::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '库存列表导出'; //并发任务数
    public static function getName(): string
    {
        return Helper::trans('backend-task.warehouse-commodities-client-excel-writer.name');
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
