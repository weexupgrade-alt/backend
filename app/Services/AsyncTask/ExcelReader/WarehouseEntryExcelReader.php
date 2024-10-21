<?php

namespace App\Services\AsyncTask\ExcelReader;

use App\BulkCommodity;
use App\Services\BackendTask\BackendTaskService;
use App\User;
use App\WarehouseEntry;
use Illuminate\Database\Eloquent\Builder;

class WarehouseEntryExcelReader extends BackendTaskService
{
    public const TYPE = 'warehouse_entry_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = WarehouseEntry::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '导入入库单';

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
