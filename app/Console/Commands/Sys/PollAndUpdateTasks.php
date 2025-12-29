<?php

namespace App\Console\Commands\Sys;

use App\BackendTask;
use App\Helper;
use App\OutboundOrder;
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
use App\Services\Business\BackendTask\BTaskCreateManifests;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PollAndUpdateTasks extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:backend-task-poll-and-update-tasks';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时轮询和更新异步任务';  // @codingStandardsIgnoreLine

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
     * 强制结束白名单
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
        BTaskCreateManifests::TYPE,//每日检视
        ChargeOrderExcelWriter::TYPE,
        ChargeOrderClientExcelWriter::TYPE,
    ];

    /**
     * Execute the console command.
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $now = Carbon::now();
        // 超时强制结束
        $timeoutPoint = Carbon::parse($now)->subSeconds(BackendTaskService::$timeOutMaxRunTime);
        $shouldEndTasks = BackendTask::query()
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->whereIn('type', $this->forceEndWhiteList)
            ->where('updated_at', '<', $timeoutPoint)
            ->limit(50)
            ->pluck('id');

        Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout query:' . json_encode($shouldEndTasks->toArray()));
        foreach ($shouldEndTasks as $_taskId) {
            $lockKey = LockDefine::backendTaskEnded($_taskId);
            try {
                Cache::put($lockKey, 1, 240); //自己用cache来上锁
                // 从配置获取后台任务服务
                $service = BackendTaskService::makeFromExisted($_taskId);
                $maxRunTime = BackendTaskService::$timeOutMaxRunTime;

                if (!$service->canEndByTimeout($maxRunTime)) {
                    Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout query:' . json_encode($shouldEndTasks->toArray()));
                    continue;
                } // 增加子类控制可能性
                if ($_taskId) {
                    // @codingStandardsIgnoreStart
                    $info = BackendTask::findOrFail($_taskId);
                    # 异步任务取消 飞书通知
                    $msg = "**【异步任务超时取消】**\n" .
                        "- backend_task_id: `{$info->id}`\n" .
                        "- 任务类型: `{$info->type}`\n" .
                        "- 用户ID: `{$info->user_id}`\n" .
                        "- 当前进度: `{$info->progress_current} / {$info->progress_total}`\n" .
                        "- 任务开始时间: `{$info->started_at}`\n" .
                        "- 最后更新时间: `{$info->updated_at}`\n";
                    Feishu::sendNotifyText($msg, Feishu::LEVEL_WARN, [Feishu::TAG_ASYNC]);
                    // @codingStandardsIgnoreEnd
                    // 移除并发锁 自动兜底操作
                    // 获取 key
                    $_targets = $info->targets;// 子任务集合
                    if (empty($_targets)) {
                        return;
                    }
                    $_targets = array_keys($_targets);
                    // 删除锁定
                    foreach ($_targets as $targets) {
                        SimpleRoughLock::delete(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $targets);
                        // 如果该子任务状态是确认中 则回滚，任务已完成但是状态还是已完成则认为该子任务异常
                        $order = OutboundOrder::query()->decideTrashed()->find($targets);
                        if ($order && $order->state == OutboundOrder::STATE_CONFIRMING) {
                            $order = OutboundOrder::find($targets);
                            $order->runEvent('cancel_confirm');
                        }
                    }
                    // 清理完成后，删除该任务的 Redis 记录
                    BackendTaskService::unmarkRunning($info->id);
                }
                \DB::transaction(function () use ($service) {
                    $service->endAllByTimeout();
                });
                Cache::put($lockKey, 1, 3600 * 3); // 锁n个小时不释放。
            } catch (\Exception $e) {
                Cache::forget($lockKey);
                Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout error:' . Helper::exceptionSimpleMsg($e));
            }
        }
        // 对很久以前的任务物理删除
        $deleteTimePoint = Carbon::parse($now)->subSeconds(3600 * 24 * 365);
        $forceDeleteTasks = BackendTask::query()
            ->where('status', '=', BackendTask::STATUS_ENDED)
            ->where('created_at', '<', $deleteTimePoint)
            ->get();
        foreach ($forceDeleteTasks as $_dTask) {
            Helper::writeLog(BackendTaskService::$logFile, 'force delete |' . json_encode($_dTask->getAttributes()));
            $_dTask->forceDelete();
        }
    }
}
