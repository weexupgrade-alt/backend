<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Commodity;

use App\AdminUser;
use App\Commodity;
use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use Illuminate\Database\Eloquent\Builder;

class CommoditiesHostExcelWriter extends BackendTaskService
{
    public const TYPE = 'admin_commodities_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = Commodity::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = 'host 产品管理导出';
    public static function getName(): string
    {
        return Helper::trans('backend-task.commodities-host-excel-writer.name');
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
