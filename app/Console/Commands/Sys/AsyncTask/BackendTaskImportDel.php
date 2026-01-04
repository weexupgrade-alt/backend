<?php

namespace App\Console\Commands\Sys\AsyncTask;

use App\BackendTask;
use App\Helper;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderBillToThirdReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderTransferReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnPlanEntryReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\StatementRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\StatementRefundExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SpecialRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\SpecialRefundExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SurchargeReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\SurchargeExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

// @codingStandardsIgnoreStart
class BackendTaskImportDel extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:backend-task-import-del';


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
        $redisKeyPatterns = [
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:outbound:*",
                'reader'   => new OutboundOrderReader(),
                'type'     => OutboundOrdersExcelReader::TYPE,
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:outbound-bill-to-third:*",
                'reader'   => new OutboundOrderBillToThirdReader(),
                'type'     => OutboundOrderBillToThirdExcelReader::TYPE,
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:outbound-customer-label:*",
                'reader'   => new OutboundOrderCustomerLabelReader(),
                'type'     => OutboundOrderCustomerLabelExcelReader::TYPE,
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:outbound-transfer:*",
                'reader'   => new OutboundOrderTransferReader(),
                'type'     => OutboundOrderTransferExcelReader::TYPE,
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:inbound:*",
                'reader'   => new InboundOrderReader(),
                'type'     => InboundOrderExcelReader::TYPE,
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:return-plan:*",
                'reader'   => new ReturnPlanEntryReader(),
                'type'     => ReturnPlanEntryExcelReader::TYPE
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:financial-transaction:statement-refund:*",
                'reader'   => new StatementRefundReader(),
                'type'     => StatementRefundExcelReader::TYPE
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:financial-transaction:special-refund:*",
                'reader'   => new SpecialRefundReader(),
                'type'     => SpecialRefundExcelReader::TYPE
            ],
            [
                'redisKey' => Helper::REDIS_KEY_PREFIX . "import:financial-transaction:surcharge:*",
                'reader'   => new SurchargeReader(),
                'type'     => SurchargeExcelReader::TYPE
            ],
        ];

        foreach ($redisKeyPatterns as $pattern) {
    $cursor = 0;
    do {
        /** @var array<int,string> $keys */
        [$cursor, $keys] = Redis::scan($cursor, ['match' => $pattern['redisKey'], 'count' => 100]);

        if (!empty($keys)) {
            foreach ($keys as $fullKey) {
                try {
                    $this->processKey($fullKey, $pattern['reader'], $pattern['type']);
                } catch (\Throwable $e) {
                    Helper::writeLog(
                        BackendTaskService::$logFile,
                        'Exception in BackendTaskImportDel for key ' . $fullKey . ': ' . $e->getMessage()
                    );
                }
            }
        }
    } while ($cursor != 0);
}

        return true;
    }

    /**
     * 处理单个 Redis key 的脏数据清理逻辑
     * @param string $fullKey
     * @param mixed $reader
     * @param string $taskType
     */
    protected function processKey(string $fullKey, $reader, string $taskType): void
    {
        // 尝试用正则解析 taskId
        // 假设 Redis key 格式：prefix:import:type:taskId:orderId
        $pattern = '/^' . preg_quote(Helper::REDIS_KEY_PREFIX, '/') . 'import:[^:]+:(\d+):[^:]+$/';
        if (!preg_match($pattern, $fullKey, $matches)) {
            Helper::writeLog(
                BackendTaskService::$logFile,
                "Invalid Redis key format: {$fullKey}"
            );
            return;
        }
        $taskId = $matches[1] ?? null;
        if (!$taskId) {
            return;
        }

        $orderId = Redis::get($fullKey);
        if (!$orderId) {
            return;
        }

        $task = BackendTask::query()
            ->where('id', $taskId)
            ->where('type', $taskType)
            ->where('status', BackendTask::STATUS_ENDED)
            ->first();
        if (!$task) {
            return;
        }
        $reader->errorDelOrder($orderId, $fullKey);

        Helper::writeLog(
            BackendTaskService::$logFile,
            'sys:backend-task-inbound-import-del:' . $fullKey
        );

        // 飞书告警
        $message = "异步导入任务异常结束，task_id: {$taskId}，order_id: {$orderId}，脏数据已自动清理，请检查";
        Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_ASYNC]);
    }
}
// @codingStandardsIgnoreEnd
