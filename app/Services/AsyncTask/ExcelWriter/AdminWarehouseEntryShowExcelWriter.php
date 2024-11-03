<?php

namespace App\Services\AsyncTask\ExcelWriter;

use App\AdminUser;
use App\Services\BackendTask\BackendTaskService;
use App\WarehouseEntry;
use Illuminate\Database\Eloquent\Builder;

class AdminWarehouseEntryShowExcelWriter extends BackendTaskService
{
    public const TYPE = 'warehouse_entry_show_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = WarehouseEntry::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '入库单详情导出';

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
