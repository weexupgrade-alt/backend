<?php

namespace App\Console\Commands\Sys;

use App\BackendTask;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

// @codingStandardsIgnoreStart
class BackendTaskInboundImportDel extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:backend-task-inbound-import-del';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时查询异步导入任务异常结束并且脏数据未被清理兜底脚本';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    protected $warehouseEntry = null;

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $redisKeyPattern = Helper::REDIS_KEY_PREFIX . "import:inbound:*";
        $cursor = 0;
        $keys = [];

        do {
            [$cursor, $batch] = Redis::scan($cursor, ['match' => $redisKeyPattern, 'count' => 100]);
            $keys = array_merge($keys, $batch);
        } while ($cursor != 0);

        foreach ($keys as $fullKey) {
            $parts = explode(':', $fullKey); // Helper::REDIS_KEY_PREFIX . import:inbound:{taskId}:{运单号} value 为 入库单ID
            $taskId = $parts[3] ?? null;
            //value 为 入库单ID
            $orderId = Redis::get($fullKey);

            if (!$taskId || !$orderId) {
                continue;
            }

            $task = BackendTask::query()
                ->where('type', InboundOrderExcelReader::TYPE)
                ->where('status', BackendTask::STATUS_ENDED)
                ->where('id', $taskId)
                ->first();

            if ($task) {
                $this->warehouseEntry = InboundOrder::withTrashed()->find($orderId);

                if ($this->warehouseEntry) {
                    DB::transaction(function () {
                        $this->warehouseEntry->boxes()->each(function ($box) {
                            $box->items()->delete();
                            $box->delete();
                        });
                        $this->warehouseEntry->delete();
                    });
                }
                Redis::del($fullKey);
                Helper::writeLog(
                    BackendTaskService::$logFile,
                    'sys:backend-task-inbound-import-del:' . $fullKey
                );
                // 飞书推送异常通知
                $message = "异步导入入库单任务异常结束，task_id: {$taskId}，inbound_order_id: {$orderId}，非正常清理脏数据，现已执行自动清理，请检查";
                Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_ASYNC]);
            }
        }

        return true;
    }
}
// @codingStandardsIgnoreEnd
