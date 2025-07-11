<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound;

use App\Helper;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Illuminate\Database\Eloquent\Builder;

class OutboundOrderBoxExcelWriter extends BackendTaskService
{
    public const TYPE = 'outbound_order_box_excel_writer';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $userType = User::class;

    protected static $action = 'print';

    public static $concurrency = 1; //并发任务数

    public static string $name = '分箱结果导出';
    public static function getName(): string
    {
        return Helper::trans('backend-task.outbound-order-box-excel-writer.name');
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
