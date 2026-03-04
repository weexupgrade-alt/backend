<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Manager\SfExpress\Inbound;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class InboundOrderExcelReader extends BackendTaskService
{
    public const TYPE = 'sf_express_inbound_order_excel_reader';

    protected static $type = self::TYPE;

    protected static $targetType = InboundOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 10; //并发任务数

    // @codingStandardsIgnoreLine
    public static string $name = '顺丰-批量导入入库单';
    public static function getName(): string
    {
        return Helper::trans('backend-task.inbound-order-excel-reader.name');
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
