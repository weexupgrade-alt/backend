<?php

namespace App\Console\Commands\Sys;

use App\BackendTask;
use App\Helper;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Commodity\CommoditiesExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\ClientInboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\InboundOrderShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrderBoxExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrdersClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return\ReturnOrderClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return\UserReturnPlanEntryExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\User\ClientUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\InventoryLogExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\WarehouseCommoditiesClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Commodity\CommoditiesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderHostShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnPlanEntriesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\User\HostUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Warehouse\WarehouseCommoditiesExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\ChargeOrder\ChargeOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\ChargeOrder\ChargeOrderClientExcelWriter;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskAdminBulkTransportStorageHistoryCharge;
use App\Services\Business\BackendTask\BTaskAdminReturnBulkStorageHistoryCharge;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PollAndEarlyWarningTasks extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:backend-task-poll-early-warning-tasks';

    // @codingStandardsIgnoreStart
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时轮询和预警异步任务';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * 白名单
     */
    protected array $forceEndWhiteList = [
        // 批量确认
        BTaskOutboundOrdersConfirm::TYPE,
        // 异步导入导出
        CommodityExcelReader::TYPE,
        InboundOrderExcelReader::TYPE,
        OutboundOrderBillToThirdExcelReader::TYPE,
        OutboundOrderCustomerLabelExcelReader::TYPE,
        OutboundOrdersExcelReader::TYPE,
        OutboundOrderTransferExcelReader::TYPE,
        ReturnOrderExcelReader::TYPE,
        ReturnPlanEntryExcelReader::TYPE,
        CommoditiesExcelWriter::TYPE,
        ClientInboundOrderExcelWriter::TYPE,
        InboundOrderShowExcelWriter::TYPE,
        OutboundOrderBoxExcelWriter::TYPE,
        OutboundOrdersClientExcelWriter::TYPE,
        ReturnOrderClientExcelWriter::TYPE,
        UserReturnPlanEntryExcelWriter::TYPE,
        ClientUserStatementsExcelWriter::TYPE,
        InventoryLogExcelWriter::TYPE,
        WarehouseCommoditiesClientExcelWriter::TYPE,
        CommoditiesHostExcelWriter::TYPE,
        InboundOrderExcelWriter::TYPE,
        InboundOrderHostShowExcelWriter::TYPE,
        OutboundOrdersExcelWriter::TYPE,
        ReturnOrderExcelWriter::TYPE,
        ReturnPlanEntriesHostExcelWriter::TYPE,
        HostUserStatementsExcelWriter::TYPE,
        WarehouseCommoditiesExcelWriter::TYPE,
        ChargeOrderExcelWriter::TYPE,
        ChargeOrderClientExcelWriter::TYPE,
    ];

    // 临时调整 60分钟 后才预警的异步任务
    protected array $forceEndWhiteList60Min = [
        // 扣费相关
        BTaskAdminBulkTransportStorageHistoryCharge::TYPE,
        BTaskAdminReturnBulkStorageHistoryCharge::TYPE,
    ];

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $now = now();
        $timeoutPoint = $now->copy()->subSeconds(BackendTaskService::$warningTime);// 20分钟
        $timeoutWhiteListPoint = $now->copy()->subSeconds(BackendTaskService::$warningWhitelistTime);// 10分
        $timeout60MinPoint = $now->copy()->subMinutes(60); // 60分钟

        $shouldEndTasks = BackendTask::query()
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->where('updated_at', '<', $timeoutPoint)
            // 不包含 60分钟白名单
            ->whereNotIn('type', $this->forceEndWhiteList60Min)
            ->pluck('id');
        // 查询白名单十分钟预警
        $shouldEndTasksWhiteList = BackendTask::query()
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->whereIn('type', $this->forceEndWhiteList)
            ->where('updated_at', '<', $timeoutWhiteListPoint)
            ->pluck('id');
        // 60分钟的白名单任务
        $shouldEndTasksWhiteList60Min = BackendTask::query()
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->whereIn('type', $this->forceEndWhiteList60Min)
            ->where('updated_at', '<', $timeout60MinPoint)
            ->pluck('id');
        $shouldEndTasks = $shouldEndTasks->merge($shouldEndTasksWhiteList)
            ->merge($shouldEndTasksWhiteList60Min);
        $shouldEndTasks = $shouldEndTasks->unique();
        Helper::writeLog(BackendTaskService::$logFile, 'PollAndEarlyWarningTasks query:' . json_encode($shouldEndTasks->toArray()));

        $allMsg = '';

        foreach ($shouldEndTasks as $_taskId) {
            $lockKey = LockDefine::backendTaskEarlyWarning($_taskId);
            $lock = Cache::lock($lockKey, 5);
            try {
                if ($lock->get()) {
                    $info = BackendTask::find($_taskId);
                    if (!$info) {
                        continue;
                    }

                    $msg = "- backend_task_id: `{$info->id}`\n" .
                        "  - 超时时长： `" . $now->diffInMinutes($info->updated_at) . "分钟`\n" .
                        "  - 任务类型: `{$info->type}`\n" .
                        "  - 用户ID: `{$info->user_id}`\n" .
                        "  - 当前进度: `{$info->progress_current} / {$info->progress_total}`\n" .
                        "  - 任务开始时间: `{$info->started_at}`\n" .
                        "  - 最后更新时间: `{$info->updated_at}`\n";
                    $allMsg .= $msg . "\n";
                }
            } finally {
                Cache::lock($lockKey)->release();
            }
        }

        if ($allMsg) {
            $finalMsg = "**【异步任务超时预警！！！超时任务总数: `{$shouldEndTasks->count()}`】**\n\n" .
                "- 超时熔断时间: `{$timeoutPoint}`\n" .
                "- 当前时间: `{$now}`\n\n" .
                $allMsg;

            Feishu::sendNotifyText($finalMsg, Feishu::LEVEL_WARN, [Feishu::TAG_ASYNC]);
        }

        Helper::writeLog(BackendTaskService::$logFile, 'PollAndEarlyWarningTasks end:' . json_encode($shouldEndTasks->toArray()));

        return true;
    }
}
