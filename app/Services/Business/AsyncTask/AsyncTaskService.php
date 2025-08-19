<?php

namespace App\Services\Business\AsyncTask;

use App\AdminUser;
use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Admin\OutboundOrdersController;
use App\Http\Requests\Admin\OutboundOrdersController\IndexRequest;
use App\Models\Async\ExportOrder;
use App\OutboundOrder;
use App\Scopes\OutboundOrderTypeScope;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrdersClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

class AsyncTaskService
{
    protected string $queue_waiting = '{redis-queue}-waiting';

    protected mixed $redis;

    // 支持大批量的导出类型
    protected array $supportWriter = [
        OutboundOrdersExcelWriter::TYPE,
        OutboundOrdersClientExcelWriter::TYPE,
        // ...
    ];

    public function __construct()
    {
        $this->redis = Redis::connection()->client();
    }

    /**
     * User: Yan
     * DateTime: 2024/7/30
     * @param string $queue 队列名称
     * @param int $delay 延迟参数
     * @return bool|int 异步服务Redis队列抛入
     * 异步服务Redis队列抛入
     */
    public function redisLPush(string $queue, $data, int $delay = 0): bool|int
    {
        try {
            $now = time();
            $data['language'] = App::getLocale();
            $package_str = json_encode([
                'id'       => rand(),
                'time'     => $now,
                'delay'    => $delay,
                'attempts' => 0,
                'queue'    => $queue,
                'data'     => $data
            ]);
            return $this->redis->lPush($this->queue_waiting . $queue, $package_str);
        } catch (\Throwable $throwable) {
            $message = $throwable->getMessage();
            $traceText = $throwable->getTraceAsString();
            // @codingStandardsIgnoreStart
            Feishu::sendNotifyText(
                '异步服务推送队列异常：' . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN,
            );
            // @codingStandardsIgnoreEnd
            Helper::writeLog('async_excel_writer_log', $message);
            return 0;
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/7/30
     * @param array $params
     * @return bool 异步回调服务
     * 异步回调服务
     * @throws LogicException
     */
    public function asyncExcelWriterCallback(array $params): bool
    {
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
        DB::transaction(function () use ($first, $params) {
            $targets = $first->targets;
            foreach ($targets as &$v) {
                $v['status'] = $params['status'];
            }
            $first->targets = $targets;
            $first->status = $params['status'];
            if (empty($params['type'])) {
                $first->progress_current = $params['status'] == BackendTask::STATUS_ENDED ? 1 : 0;
                $first->succeed_num = $params['status'] == BackendTask::STATUS_ENDED ? 1 : 0;
            }
            if ($params['status'] == BackendTask::STATUS_ENDED) {
                $first->ended_at = Carbon::now();
                $first->download_url = !empty($params['download_url']) ? $params['download_url'] : '';
                if (!empty($params['error_log_download_url'])) {
                    $first->error_log_download_url = $params['error_log_download_url'];
                }
                // json格式错误日志
                if (!empty($params['error_log_json'])) {
                    $first->error_log_json = $params['error_log_json'];
                }
            }
            $first->save();
        });
        $lock->release();
        return true;
    }

    /**
     * User: Yan
     * DateTime: 2024/8/30
     * 导入回调插入接口
     */
    public function asyncExcelReaderTask(array $params)
    {
        // 根据backend-task任务id查询对应的reader
        $readerType = BackendTask::query()->where('id', $params['id'])->value('type');
        $backendTaskTypes = config('backend_task.types');
        $reflectionClass = new $backendTaskTypes[$readerType]['reader'](
            $params['user_id'],
            $backendTaskTypes[$readerType]['reader']
        );
        return $reflectionClass->setRow($params['data'], $params['user_id'], $params['id']);
    }

    public function asyncWriterCheckData(array $params)
    {
        $backendTaskTypes = config('backend_task.types');
        $reflectionClass = new $backendTaskTypes[$params['type']]['reader'](
            $params['user_id'],
            $backendTaskTypes[$params['type']]['reader']
        );
        return $reflectionClass->checkData($params['user_id'], $params['data']);
    }

    /**
     * @param $taskId
     *
     * 大批量导出-记录本次导出 IDs
     * @param $request
     * @return true
     * @throws LogicException
     * @throws BindingResolutionException
     */
    public function asyncExcelWriterTaskData($taskId, $request): bool
    {
        // 异步任务是否存在
        $task = BackendTask::query()->where('id', $taskId)->first();
        if (!$task || !in_array($task->type, $this->supportWriter)) {
            throw new LogicException(Helper::trans('async-task.async-excel-writer-callback.task-not-found'));
        }

        // 查询表是否存在该 taskId 的数据
        $exists = ExportOrder::query()->where('task_id', $taskId)->exists();
        if ($exists) {
            // 存在则删除
            ExportOrder::query()->where('task_id', $taskId)->delete();
        }
        // 根据不同类型获取不同类型的订单 ID
        switch ($task->type) {
            case OutboundOrdersClientExcelWriter::TYPE:
                $indexRequest = IndexRequest::create(
                    '/outbound-orders',
                    'GET',
                    array_merge($request->all(), ['getIds' => true])
                );
                $indexRequest->setMethod('GET');
                $this->createWriterTaskData((new OutboundOrdersController())->index($indexRequest), $taskId);
                break;
            case OutboundOrdersExcelWriter::TYPE:
                $user = AdminUser::query()->find($request->input('AdminUserId'));
                if (!$user) {
                    throw new \InvalidArgumentException("AdminUserId is required");
                }
                /** @psalm-suppress InvalidArgument */
                Auth::guard('admin')->login($user);
                $indexRequest = IndexRequest::create(
                    '/admin/outbound-orders',
                    'GET',
                    array_merge($request->all(), [
                        'getIds' => true ,// 标识我要查询本次所有的订单 Id
                        'export_excel_mock_admin_route' => true // 标识模拟 admin 路由，用于 excel 导出
                    ])
                );
                $indexRequest->setMethod('GET');
                app()->instance('request', $indexRequest);
                $this->createWriterTaskData((new OutboundOrdersController())->index($indexRequest), $taskId);
                break;
        }
        return true;
    }

    public function createWriterTaskData($model, $taskId): bool
    {
        $limit = 1000000;           // 总处理条数
        $batchSize = 50000;        // 每批从源表取多少
        $jsonChunkSize = 1000;     // 每条 JSON 存多少订单 ID
        $processed = 0;
        $lastId = 0;
        $exportDb = DB::getPdo();

        while ($processed < $limit) {
            $currentBatch = min($batchSize, $limit - $processed);
            // 子查询：取本批订单
            $QueryTID = $model
                ->where('id', '>', $lastId)
                ->orderBy('id', 'asc')
                ->limit($currentBatch);
            $subQuerySql = $QueryTID->toBase()->select('id')->toSql();
            $subBindings = $QueryTID->getBindings();

            // 插入 export_orders
            $insertSql = "
INSERT INTO export_orders (task_id, order_ids)
SELECT ?, json_agg(id)
FROM (
    SELECT id, floor((row_number() OVER (ORDER BY id) - 1)/$jsonChunkSize) AS grp
    FROM ($subQuerySql) AS numbered
) AS sub
GROUP BY grp
ORDER BY grp
";
            $bindings = array_merge([$taskId], $subBindings);
            /** @psalm-suppress all */
            $stmt = $exportDb->prepare($insertSql);
            $stmt->execute($bindings);

            // 更新 lastId：取本批实际最大订单 ID
            $maxIdSql = "
SELECT order_ids
FROM export_orders
WHERE task_id = ?
ORDER BY id DESC
LIMIT 1;
";
            /** @psalm-suppress all */
            $stmt = $exportDb->prepare($maxIdSql);
            $stmt->execute([$taskId]);

            $orderIdsJson = $stmt->fetchColumn();
            $lastIdRow = json_decode($orderIdsJson, true);
            $lastIdRow = is_array($lastIdRow) && !empty($lastIdRow) ? max($lastIdRow) : 0;
            if ($lastId >= $lastIdRow) {
                break; // 没有更多数据
            }
            $lastId = (int)$lastIdRow;

            $processed += $currentBatch;
        }
        return true;
    }


    /**
     * @param $taskId
     *
     * 大批量导出-获取导出数据
     * @return array
     * @throws LogicException|BindingResolutionException
     */
    public function asyncExcelWriterTaskGetData($taskId, $request): array
    {
        // 异步任务是否存在
        $task = BackendTask::query()->where('id', $taskId)->first();
        if (!$task || !in_array($task->type, $this->supportWriter)) {
            throw new LogicException(Helper::trans('async-task.async-excel-writer-callback.task-not-found'));
        }
        $exportOrders = ExportOrder::query()->where('task_id', $taskId)->orderBy('id', 'desc')->exists();
        if (!$exportOrders) {
            return ['data' => [], 'state' => 'end'];
        }
        $exportOrder = ExportOrder::query()->where('task_id', $taskId)->orderBy('id', 'asc')->first();
        $orderIds = array_reverse($exportOrder->order_ids);
        $orderIds = implode(',', $orderIds);
        // 根据不同类型获取不同类型的订单 ID
        switch ($task->type) {
            case OutboundOrdersClientExcelWriter::TYPE:
            case OutboundOrdersExcelWriter::TYPE:
                $indexRequest = IndexRequest::create(
                    '/outbound-orders',
                    'GET',
                    array_merge($request->all(), ['exportExcel' => true, 'ids' => $orderIds, 'getExportList' => true])
                );
                $indexRequest->setMethod('GET');
                $list = (new OutboundOrdersController())->index($indexRequest);
                $exportOrder->delete();
                return ['data' => $list, 'state' => 'continue'];
        }
        return ['data' => [], 'state' => 'continue'];
    }
}
