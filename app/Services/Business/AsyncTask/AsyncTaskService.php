<?php

namespace App\Services\Business\AsyncTask;

use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Async\ExportOrder;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Commodity\CommoditiesExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\ClientInboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrdersClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\InventoryLogExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\WarehouseCommoditiesClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Commodity\CommoditiesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Warehouse\WarehouseCommoditiesExcelWriter;
use App\Services\Business\AsyncTask\Handlers\CommoditiesAdminTaskHandler;
use App\Services\Business\AsyncTask\Handlers\CommoditiesClientTaskHandler;
use App\Services\Business\AsyncTask\Handlers\InboundOrdersAdminTaskHandler;
use App\Services\Business\AsyncTask\Handlers\InboundOrdersClientTaskHandler;
use App\Services\Business\AsyncTask\Handlers\InventoryLogTaskHandler;
use App\Services\Business\AsyncTask\Handlers\OutboundOrdersAdminTaskHandler;
use App\Services\Business\AsyncTask\Handlers\OutboundOrdersTaskHandler;
use App\Services\Business\AsyncTask\Handlers\WarehouseCommoditiesAdminTaskHandler;
use App\Services\Business\AsyncTask\Handlers\WarehouseCommoditiesClientTaskHandler;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * 异步任务服务类
 *
 * 负责处理大批量数据导出任务的异步处理，包括：
 * 1. Redis队列管理
 * 2. 任务回调处理
 * 3. 导出数据分批处理
 * 4. 多种业务类型的统一管理
 *
 * @author Yan
 * @since 2024/7/30
 */
class AsyncTaskService
{
    /** WebMan Redis队列等待前缀 */
    private const QUEUE_WAITING = '{redis-queue}-waiting';

    /** 每批从源表获取的记录数量 */
    private const BATCH_SIZE = 50000;

    /** 每个JSON块存储的订单ID数量 */
    private const JSON_CHUNK_SIZE = 1000;

    /** 总处理记录数上限 */
    private const LIMIT = 1000000;

    /** Redis连接实例 */
    private $redis;

    /** 支持的导出器类型列表 */
    private array $supportedWriters = [
        OutboundOrdersExcelWriter::TYPE,                    // 出库订单导出器(Host)
        OutboundOrdersClientExcelWriter::TYPE,              // 出库订单导出器(Client)
        CommoditiesHostExcelWriter::TYPE,                   // 产品导出器(Host)
        CommoditiesExcelWriter::TYPE,                       // 产品导出器(Client)
        InboundOrderExcelWriter::TYPE,                      // 入库订单导出(Host)
        ClientInboundOrderExcelWriter::TYPE,                // 入库订单导出(Client)
        InventoryLogExcelWriter::TYPE,                      // 库存导出
        WarehouseCommoditiesExcelWriter::TYPE,              // 仓库产品导出器(Host)
        WarehouseCommoditiesClientExcelWriter::TYPE         // 仓库产品导出器(Client)
        // ...
    ];

    /** 任务处理器映射表，使用策略模式管理不同类型的任务处理逻辑 */
    private array $taskHandlers = [];

    /**
     * 构造函数
     * 初始化Redis连接和任务处理器
     */
    public function __construct()
    {
        $this->redis = Redis::connection()->client();
        $this->initializeTaskHandlers();
    }

    /**
     * 初始化任务处理器映射表
     *
     * 使用策略模式，为每种导出类型配置对应的处理器实例
     */
    private function initializeTaskHandlers(): void
    {
        $this->taskHandlers = [
            // 出库订单相关
            OutboundOrdersClientExcelWriter::TYPE => new OutboundOrdersTaskHandler(),
            OutboundOrdersExcelWriter::TYPE => new OutboundOrdersAdminTaskHandler(),

            // 产品相关
            CommoditiesHostExcelWriter::TYPE => new CommoditiesAdminTaskHandler(),
            CommoditiesExcelWriter::TYPE => new CommoditiesClientTaskHandler(),

            // 入库订单
            InboundOrderExcelWriter::TYPE => new InboundOrdersAdminTaskHandler(),
            ClientInboundOrderExcelWriter::TYPE => new InboundOrdersClientTaskHandler(),

            // 出入库日志相关
            InventoryLogExcelWriter::TYPE => new InventoryLogTaskHandler(),

            // 库存相关
            WarehouseCommoditiesExcelWriter::TYPE => new WarehouseCommoditiesAdminTaskHandler(),
            WarehouseCommoditiesClientExcelWriter::TYPE => new WarehouseCommoditiesClientTaskHandler(),
        ];
    }

    /**
     * 将任务数据推送到Redis队列
     *
     * 将异步任务数据封装后推送到指定的Redis队列中，供后台worker进程处理
     * 包含错误处理和异常通知机制
     *
     * @param string $queue 队列名称，用于区分不同类型的任务
     * @param $data // 任务数据，将被序列化后存储
     * @param int $delay 延迟执行时间（秒），默认为0表示立即执行
     * @return bool|int 成功时返回队列长度，失败时返回0
     */
    public function redisLPush(string $queue, $data, int $delay = 0): bool|int
    {
        try {
            $now = time();
            // 添加当前语言环境到任务数据中，确保任务执行时使用正确的语言
            $data['language'] = App::getLocale();
            $data['request_id'] = request()->header('z-request-id') ?? '';
            // 构建标准的队列任务数据包
            $package_str = json_encode([
                'id'       => rand(),           // 任务唯一标识
                'time'     => $now,             // 创建时间戳
                'delay'    => $delay,           // 延迟执行时间
                'attempts' => 0,                // 重试次数
                'queue'    => $queue,           // 队列名称
                'data'     => $data             // 实际任务数据
            ]);

            // 推送到Redis队列
            return $this->redis->lPush(self::QUEUE_WAITING . $queue, $package_str);
        } catch (\Throwable $throwable) {
            // 异常处理：记录日志并发送通知
            $message = $throwable->getMessage();
            $traceText = $throwable->getTraceAsString();

            // 发送飞书通知，告知队列推送异常
            // @codingStandardsIgnoreStart
            Feishu::sendNotifyText(
                '异步服务推送队列异常：' . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN,
            );
            // @codingStandardsIgnoreEnd

            // 记录详细错误日志
            Helper::writeLog('async_excel_writer_log', $message);
            return 0;
        }
    }

    /**
     * 异步Excel导出任务回调处理
     *
     * 处理异步导出任务完成后的回调，更新任务状态、进度和结果信息
     * 使用分布式锁确保并发安全性
     *
     * @param array $params 回调参数，包含任务ID、状态、下载链接等信息
     * @return bool 处理成功返回true
     * @throws LogicException 当任务不存在或已被处理时抛出异常
     */
    public function asyncExcelWriterCallback(array $params): bool
    {
        // 使用分布式锁防止并发处理同一个任务
        $lock = Cache::lock(LockDefine::invOrderChecking($params['id']), 50);
        if (!$lock->get()) {
            throw new LogicException(Helper::trans('async-task.async-excel-writer-callback.task-exists'));
        }

        $model = new BackendTask();

        /** @var BackendTask|null $first */
        $first = $model->query()->where('id', $params['id'])->first();
        if (is_null($first)) {
            throw new LogicException(Helper::trans('async-task.async-excel-writer-callback.task-not-found'));
        }

        // 使用数据库事务确保数据一致性
        DB::transaction(function () use ($first, $params) {
            // 更新所有目标的状态
            $targets = $first->targets;
            foreach ($targets as &$v) {
                $v['status'] = $params['status'];
            }
            $first->targets = $targets;
            $first->status = $params['status'];

            // 如果没有指定类型，更新进度和成功数量
            if (empty($params['type'])) {
                $first->progress_current = $params['status'] == BackendTask::STATUS_ENDED ? 1 : 0;
                $first->succeed_num = $params['status'] == BackendTask::STATUS_ENDED ? 1 : 0;
            }

            // 如果任务已完成，设置完成时间和下载链接
            if ($params['status'] == BackendTask::STATUS_ENDED) {
                $first->ended_at = Carbon::now();
                $first->download_url = !empty($params['download_url']) ? $params['download_url'] : '';

                // 设置错误日志下载链接（如果有）
                if (!empty($params['error_log_download_url'])) {
                    $first->error_log_download_url = $params['error_log_download_url'];
                }

                // 设置JSON格式的错误日志（如果有）
                if (!empty($params['error_log_json'])) {
                    $first->error_log_json = $params['error_log_json'];
                }
            }

            $first->save();
        });

        // 释放分布式锁
        $lock->release();
        return true;
    }

    /**
     * 异步Excel导入任务数据处理
     *
     * 处理Excel导入任务的单行数据，根据任务类型动态创建对应的Reader实例
     * 并调用其setRow方法进行数据处理
     *
     * @param array $params 包含任务ID、用户ID和数据的参数数组
     */
    public function asyncExcelReaderTask(array $params): mixed
    {
        // 根据后台任务ID查询对应的Reader类型
        $readerType = BackendTask::query()->where('id', $params['id'])->value('type');
        $backendTaskTypes = config('backend_task.types');
        $user_id = isset($params['user_id']) ? $params['user_id'] : $params['admin_user_id'];

        // 动态创建对应的Reader实例
        $reflectionClass = new $backendTaskTypes[$readerType]['reader'](
            $user_id,
            $backendTaskTypes[$readerType]['reader']
        );

        // 调用Reader的setRow方法处理单行数据
        return $reflectionClass->setRow($params['data'], $user_id, $params['id']);
    }

    /**
     * 异步导出数据校验
     *
     * 在正式导出前对数据进行校验，确保数据格式正确性
     * 根据任务类型动态创建对应的Reader实例进行校验
     *
     * @param array $params 包含任务类型、用户ID和待校验数据的参数数组
     */
    public function asyncWriterCheckData(array $params): mixed
    {
        $backendTaskTypes = config('backend_task.types');

        $user_id = isset($params['user_id']) ? $params['user_id'] : $params['admin_user_id'];

        // 动态创建对应的Reader实例用于数据校验
        $reflectionClass = new $backendTaskTypes[$params['type']]['reader'](
            $user_id,
            $backendTaskTypes[$params['type']]['reader']
        );

        // 调用Reader的checkData方法进行数据校验
        return $reflectionClass->checkData($user_id, $params['data']);
    }

    /**
     * 大批量导出任务数据预处理
     *
     * 为大批量导出任务预先收集所有需要导出的数据ID，并分批存储到export_orders表中
     * 这样可以避免在实际导出时因数据量过大而导致的内存溢出问题
     *
     * 处理流程：
     * 1. 验证任务是否存在且支持
     * 2. 清理可能存在的旧数据
     * 3. 根据任务类型获取对应的处理器
     * 4. 调用处理器获取查询构建器
     * 5. 分批处理数据并存储ID
     *
     * @param Request $request HTTP请求对象，包含查询条件
     * @return bool 处理成功返回true
     * @throws LogicException 当任务不存在或不支持时抛出异常
     */
    public function asyncExcelWriterTaskData($taskId, Request $request): bool
    {
        // 验证任务是否存在且在支持的导出器列表中
        $task = $this->validateTask($taskId);

        // 清理该任务之前可能存在的导出数据，确保数据一致性
        $this->clearExistingTaskData($taskId);

        // 根据任务类型获取对应的处理器实例
        $handler = $this->getTaskHandler($task->type);

        // 调用处理器获取查询构建器，包含所有查询条件
        $model = $handler->getTaskData($request);

        // 分批处理数据并创建导出任务数据
        return $this->createWriterTaskData($model, $taskId, $task->type);
    }

    /**
     * 分批创建导出任务数据
     *
     * 将大批量的导出数据按批次处理，避免内存溢出问题
     * 每批数据的ID会被分组存储到export_orders表中，供后续分批导出使用
     *
     * 处理机制：
     * 1. 分批从源表获取数据ID（每批BATCH_SIZE条）
     * 2. 将每批数据按JSON_CHUNK_SIZE分组存储
     * 3. 使用json_agg函数聚合ID
     * 4. 通过lastId游标避免重复处理
     *
     * @param Builder $model Eloquent查询构建器，包含所有查询条件
     * @param string|null $type 任务类型，某些特殊类型需要特殊处理
     * @return bool 处理成功返回true
     */
    public function createWriterTaskData(Builder $model, $taskId, ?string $type = null, int $chunkSize = self::JSON_CHUNK_SIZE): bool
    {
        $processed = 0;      // 已处理的记录数
        $lastId = 0;         // 上次处理的最大ID，用作游标
        $exportDb = DB::getPdo(); // 获取PDO连接以执行原生SQL
        if (
            in_array($type, [// 入库单查询速度比较慢 减少数量提高速度
            InboundOrderExcelWriter::TYPE,
            ClientInboundOrderExcelWriter::TYPE
            ])
        ) {
            $chunkSize = 500;
        }
        // 循环处理直到达到处理上限或没有更多数据
        while ($processed < self::LIMIT) {
            $currentBatch = min(self::BATCH_SIZE, self::LIMIT - $processed);

            // 根据任务类型构建不同的子查询
            // 导出库存类型需要特殊处理，使用commodities.id作为主键
            if (
                in_array($type, [
                WarehouseCommoditiesExcelWriter::TYPE,
                WarehouseCommoditiesClientExcelWriter::TYPE
                ])
            ) {
                $QueryTID = $model
                    ->where('commodities.id', '>', $lastId)
                    ->orderBy('id', 'asc')
                    ->limit($currentBatch);
                $subQuerySql = $QueryTID->toBase()->select('commodities.id')->toSql();
            } else {
                // 普通类型使用标准的id字段
                $QueryTID = $model
                    ->where('id', '>', $lastId)
                    ->orderBy('id', 'asc')
                    ->limit($currentBatch);
                $subQuerySql = $QueryTID->toBase()->select('id')->toSql();
            }

            $subBindings = $QueryTID->getBindings();

            // 构建插入export_orders表的SQL
            // 使用窗口函数和分组将ID按JSON_CHUNK_SIZE分组存储
            $insertSql = "
INSERT INTO export_orders (task_id, order_ids)
SELECT ?, json_agg(id)
FROM (
    SELECT id, floor((row_number() OVER (ORDER BY id) - 1)/" . $chunkSize . ") AS grp
    FROM ($subQuerySql) AS numbered
) AS sub
GROUP BY grp
ORDER BY grp
";
            $bindings = array_merge([$taskId], $subBindings);
            /** @psalm-suppress all */
            $stmt = $exportDb->prepare($insertSql);
            // $bindings 确保所有的 true 和 false 是布尔值
            foreach ($bindings as $key => $value) {
                if ($value === true) {
                    $bindings[$key] = 1;
                } elseif ($value === false) {
                    $bindings[$key] = 0;
                }
            }
            $stmt->execute($bindings);

            // 获取本批次处理的最大ID，用于下次查询的游标
            $lastIdRow = ExportOrder::query()
                ->where('task_id', $taskId)
                ->orderBy('id', 'DESC')
                ->value('order_ids');
            $lastIdRow = is_array($lastIdRow) && !empty($lastIdRow) ? max($lastIdRow) : 0;

            // 如果没有新的ID，说明数据已处理完毕
            if ($lastId >= $lastIdRow) {
                break;
            }

            $lastId = (int)$lastIdRow;
            $processed += $currentBatch;
        }

        return true;
    }


    /**
     * 获取大批量导出任务的分批数据
     *
     * 从export_orders表中获取下一批需要导出的数据ID，并调用对应的处理器获取实际数据
     * 这是分批导出机制的核心方法，每次调用返回一批数据供导出使用
     *
     * 处理流程：
     * 1. 验证任务是否存在且支持
     * 2. 获取下一批待导出的订单ID
     * 3. 如果没有更多数据，返回结束状态
     * 4. 格式化订单ID为逗号分隔的字符串
     * 5. 调用对应处理器获取实际数据
     * 6. 删除已处理的批次记录
     * 7. 返回数据和继续状态
     *
     * @param Request $request HTTP请求对象，包含查询参数
     * @return array 包含数据和状态的数组，格式：['data' => mixed, 'state' => 'continue'|'end']
     * @throws LogicException 当任务不存在或不支持时抛出异常
     */
    public function asyncExcelWriterTaskGetData($taskId, Request $request): array
    {
        // 验证任务是否存在且在支持的导出器列表中
        $task = $this->validateTask($taskId);

        // 获取下一批待处理的导出订单数据
        $exportOrder = $this->getNextExportOrder($taskId);
        if (!$exportOrder) {
            // 没有更多数据，返回结束状态
            return ['data' => [], 'state' => 'end'];
        }

        // 将订单ID数组格式化为逗号分隔的字符串，供查询使用
        $orderIds = $this->formatOrderIds($exportOrder->order_ids);

        // 根据任务类型获取对应的处理器并获取实际数据
        $handler = $this->getTaskHandler($task->type);
        $list = $handler->getExportData($request, $orderIds);

        // 删除已处理的批次记录，避免重复处理
        $exportOrder->delete();

        // 返回数据和继续状态，表示还有更多批次需要处理
        return ['data' => $list, 'state' => 'continue'];
    }

    /**
     * 验证任务是否存在且受支持
     *
     * 检查指定的任务ID是否存在于数据库中，并且任务类型在支持的导出器列表中
     * 这是所有导出操作的前置验证步骤
     *
     * @throws LogicException 当任务不存在或类型不受支持时抛出异常
     */
    private function validateTask($taskId)
    {
        $task = BackendTask::query()->where('id', $taskId)->first();
        if (!$task || !in_array($task->type, $this->supportedWriters)) {
            throw new LogicException(Helper::trans('async-task.async-excel-writer-callback.task-not-found'));
        }
        return $task;
    }

    /**
     * 清理指定任务的已存在导出数据
     *
     * 在开始新的导出任务前，删除该任务之前可能存在的导出数据记录
     * 确保数据的一致性，避免重复或冲突的数据
     *
     * @param $taskId
     */
    private function clearExistingTaskData($taskId)
    {
        ExportOrder::query()->where('task_id', $taskId)->delete();
    }

    /**
     * 根据任务类型获取对应的处理器实例
     *
     * 使用策略模式，根据任务类型返回对应的处理器实例
     * 每个处理器都实现了TaskHandlerInterface接口
     *
     * @param string $type 任务类型标识
     * @return TaskHandlerInterface 对应的任务处理器实例
     * @throws LogicException 当任务类型不受支持时抛出异常
     */
    private function getTaskHandler(string $type): TaskHandlerInterface
    {
        if (!isset($this->taskHandlers[$type])) {
            throw new LogicException("Unsupported task type: {$type}");
        }
        return $this->taskHandlers[$type];
    }

    /**
     * 获取指定任务的下一批导出订单数据
     *
     * 从export_orders表中按ID升序获取下一批待处理的导出数据
     * 如果没有数据则返回null，表示所有批次已处理完毕
     *
     * 下一批导出订单数据，无数据时返回null
     */
    private function getNextExportOrder($taskId)
    {
        $exists = ExportOrder::query()->where('task_id', $taskId)->exists();
        if (!$exists) {
            return null;
        }
        return ExportOrder::query()->where('task_id', $taskId)->orderBy('id', 'asc')->first();
    }

    /**
     * 格式化订单ID数组为查询字符串
     *
     * 将存储在数据库中的订单ID数组转换为逗号分隔的字符串格式
     * 用于SQL查询的IN条件，同时反转数组顺序以优化查询性能
     *
     * @param array $orderIds 订单ID数组
     * @return string 逗号分隔的订单ID字符串
     */
    private function formatOrderIds(array $orderIds): string
    {
        return implode(',', array_reverse($orderIds));
    }
}
