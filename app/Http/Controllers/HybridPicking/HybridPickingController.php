<?php

namespace App\Http\Controllers\HybridPicking;

use App\Console\Commands\Sys\Hybrid\HybridOrderJobCheck;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HybridPicking\HybridPickingController\HybridPickingOrderJobResultRequest;
use App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController\HybridPickingCompleteTaskRequest;
use App\Jobs\HybridPicking\HybridPickingCallbackJob;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Request;

// @codingStandardsIgnoreStart
class HybridPickingController extends Controller
{
    protected function commonCheck(array $requestData)
    {
        // 同一个 requestId 的回调是否已处理
        $processed = false;
        if (isset($requestData['RequestId'])) {
            $processed = HybridPickingOrderJobEventLog::query()
            ->where('jobable_type', HybridPickingOrderJob::class)
            ->where('jobable_id', $requestData['JobId'])
            ->where('request_id', $requestData['RequestId'])
            ->where('event_name', $requestData['EventType'])
            ->exists();
        }

        // 处理过，则对日志进行标记
        if ($processed) {
            $requestData['remark'] = '回调已处理，跳过。';
        }

        // 写入回调日志
        $eventResult = HybridPickingOrderJob::$callbackEventsMap[$requestData['EventType']] ?? '';

        if ($requestData['EventType'] == 'PICKCOMPLETE' || $requestData['EventType'] == 'PICK') {
            $tasks = $requestData['JobTasks']['OrderJobResultTask'];
            if (0 == count(array_filter($tasks, 'is_array'))) {
                $tasks = [$tasks];
            }
            $exceptions = collect($tasks)->map(function ($item) {
                return [
                    'IsException' => isset($item['ExceptionCode']) && !empty($item['ExceptionCode']),
                    'ExceptionCode'   => $item['ExceptionCode'] ?? '',
                    'ExceptionReason' => $item['ExceptionReason'] ?? ''
                ];
            });
            if ($exceptions->sum('IsException') > 0) {
                $eventResult .= '-异常';
                $requestData['EventInfo'] .= '-缺货';
                $array = $exceptions->toArray();
                $requestData['IsException'] = true;
                $requestData['ExceptionCode'] = join(',', array_column($array, 'ExceptionCode'));
                $requestData['ExceptionReason'] = join(',', array_column($array, 'ExceptionReason'));
            }
        }

        /** @var HybridPickingOrderJobEventLog $hybridPickingOrderJobEventLog */
        $hybridPickingOrderJobEventLog = HybridPickingOrderJob::callBackLog($requestData, HybridPickingOrderJob::class, $eventResult);

        return [$requestData, $processed, $hybridPickingOrderJobEventLog];
    }

    /**
     * orderJobResult
     * 一次提交多个拣货作业
     */
    public function orderJobResult(HybridPickingOrderJobResultRequest $request)
    {
        $callBackDatas = $request->validated();
        // 格式化回调数据
        $callBackFormatDatas = [];
        foreach ($callBackDatas['order_jobs'] as $callbackData) {
            $orderJob = HybridPickingOrderJob::query()
                ->with('tasks')
                ->withTrashed()
                ->find($callbackData['id']);
            if($orderJob->state != HybridPickingOrderJob::STATE_PICKING){
                continue; // 跳过非进行中的作业
            }
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '完成拣货',
                'JobId' => $orderJob->id,
                'JobStatus' => $orderJob->state,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'ToteId' => $orderJob->label_sn,
                'ToteName' => $orderJob->tote_sn,
                'JobStation' => 'WAREHOUSE',
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($callbackData['tasks'] as $task) {
                $orderJobTask = $orderJob->tasks()->find($task['id']);
                if (!$orderJobTask->canPickComplete()) {
                    throw new LogicException("任务 {$orderJobTask->id} 状态 {$orderJobTask->state} 不是进行中或已分拣，不能完成拣货");
                }
                $orderJobResultTasks[] = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => $task['exec_qty'],
                    'ExecUser' => $task['exec_user'] ?? auth()->user()->name,
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => $task['exception_code'] ?? '',
                    'ExceptionReason' => $task['exception_reason'] ?? '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            $callBackFormatDatas[] = $data;
        }

        foreach ($callBackFormatDatas as $callBackFormatData) {
            try {
                list($requestData,$processed,$hybridPickingOrderJobEventLog) = $this->commonCheck($callBackFormatData);
                // 未处理过则进行回调处理
                if (!$processed) {
                   /** @var HybridPickingOrderJob $orderJob */
                    $orderJob = HybridPickingOrderJob::query()->withTrashed()->find($requestData['JobId']);

                    if (!$orderJob) { /** @phpstan-ignore-line */
                        $errorMsg = '混合拣货回调异常：作业不存在';
                        Feishu::sendNotifyText($errorMsg . $request->getContent(), Feishu::LEVEL_ERROR, [
                            Feishu::TAG_HYBRID_PICKING
                        ]);
                        $hybridPickingOrderJobEventLog->is_exception = true;
                        $hybridPickingOrderJobEventLog->exception_code = HybridPickingOrderJobEventLog::EXCEPTION_JOB_NOT_FOUND;
                        $hybridPickingOrderJobEventLog->exception_reason = $errorMsg;
                        $hybridPickingOrderJobEventLog->save();
                    } else {
                        HybridPickingCallbackJob::dispatch([
                            'hybrid_picking_order_job_id' => $orderJob->id,
                            'requestData' => $requestData,
                            'hybridPickingOrderJobEventLogId' => $hybridPickingOrderJobEventLog->id,
                        ]);
                    }
                }
            } catch (LogicException $e) {
                return $this->response([], $e->getMessage(), 400);
            }
        }

        return $this->response();
    }


    public function completeTask(HybridPickingCompleteTaskRequest $request)
    {
        $id = $request->input('id');
        $tasks = $request->input('tasks');

        // 格式化回调数据
        $callBackFormatDatas = [];

        $orderJob = HybridPickingOrderJob::query()
            ->with('tasks')
            ->withTrashed()
            ->find($id);
        if($orderJob->state != HybridPickingOrderJob::STATE_PICKING){
            return $this->response(); // 跳过非进行中的作业
        }
        $data = [
            'EventType' => 'PICK',
            'EventInfo' => '拣货',
            'JobId' => $orderJob->id,
            'JobStatus' => $orderJob->state,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobStation' => 'WAREHOUSE',
            'ToteId' => $orderJob->label_sn,
            'ToteName' => $orderJob->tote_sn,
            'JobRobot' => null,
            'JobMethod' => $orderJob->job_method,
            'RequestId' => HybridPickingOrderJob::createRequestId(),
            'JobTasks' => [
                'OrderJobResultTask' => []
            ]
        ];

        $orderJobResultTasks = [];
        foreach ($tasks as $task) {
            $orderJobTask = $orderJob->tasks()->find($task['id']);
            if (!$orderJobTask->canPick()) {
                throw new LogicException("任务 {$orderJobTask->id} 状态不是进行中，不能完成分拣");
            }
            $orderJobResultTasks[] = [
                'JobTaskId' => $orderJobTask->id,
                'OrderId' => $orderJobTask->order_sn,
                'OrderLineId' => $orderJobTask->order_line_id,
                'OrderTaskId' => $orderJobTask->order_task_id,
                'CustOwner' => $orderJobTask->cust_owner,
                'SiteId' => $orderJobTask->site_id,
                'TaskStatus' => 'COMPLETED',
                'TaskType' => $orderJobTask->task_type,
                'TaskLocation' => $orderJobTask->task_location,
                'TaskQty' => $orderJobTask->task_qty,
                'ExecQty' => $task['exec_qty'],
                'ExecUser' => $task['exec_user'] ?? auth()->user()->name,
                'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                'ExecRobot' => null,
                'ItemNo' => $orderJobTask->item_no,
                'ExceptionCode' => $task['exception_code'] ?? '',
                'ExceptionReason' => $task['exception_reason'] ?? '',
            ];
        }
        $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
        $callBackFormatDatas[] = $data;

        foreach ($callBackFormatDatas as $callBackFormatData) {
            try {
                list($requestData,$processed,$hybridPickingOrderJobEventLog) = $this->commonCheck($callBackFormatData);
                // 未处理过则进行回调处理
                if (!$processed) {
                    /** @var HybridPickingOrderJob $orderJob */
                    $orderJob = HybridPickingOrderJob::query()->withTrashed()->find($requestData['JobId']);

                    if (!$orderJob) { /** @phpstan-ignore-line */
                        $errorMsg = '混合拣货回调异常：作业不存在';
                        Feishu::sendNotifyText($errorMsg . $request->getContent(), Feishu::LEVEL_ERROR, [
                            Feishu::TAG_HYBRID_PICKING
                        ]);
                        $hybridPickingOrderJobEventLog->is_exception = true;
                        $hybridPickingOrderJobEventLog->exception_code = HybridPickingOrderJobEventLog::EXCEPTION_JOB_NOT_FOUND;
                        $hybridPickingOrderJobEventLog->exception_reason = $errorMsg;
                        $hybridPickingOrderJobEventLog->save();
                    } else {
                        HybridPickingCallbackJob::dispatch([
                            'hybrid_picking_order_job_id' => $orderJob->id,
                            'requestData' => $requestData,
                            'hybridPickingOrderJobEventLogId' => $hybridPickingOrderJobEventLog->id,
                        ]);
                    }
                }
            } catch (LogicException $e) {
                return $this->response([], $e->getMessage(), 400);
            }
        }

        return $this->response();
    }

    public function resortFinish(Request $request)
    {
        $tasks = $request->input('tasks');
        if(!$tasks){
            throw new LogicException('参数 tasks 不能为空');
        }
        // 格式化回调数据
        $callBackFormatDatas = [];
        $finishedWallCell = null; // 已完成的分拣墙格子
        foreach ($tasks as $task) {
            $orderJob = HybridPickingOrderJob::query()
                ->with('tasks')
                ->withTrashed()
                ->find($task['job_id']);

            if (!$orderJob) {
                continue; // 跳过不存在的作业
            }

            if($orderJob->state != HybridPickingOrderJob::STATE_RESORTING){
                continue; // 跳过非进行中的作业
            }

            if($orderJob->job_method != HybridPickingOrderJob::JOB_METHOD_STANDARD){
                continue; // 跳过非标准作业
            }

            $orderJobTask = $orderJob->tasks()->find($task['id']);
            if (!$orderJobTask) {
                continue; // 跳过不存在的任务
            }

            if (!$orderJobTask->canPut()) {
                throw new LogicException("任务 {$orderJobTask->id} 状态 {$orderJobTask->state} 不是已拣货，不能完成二次分拣");
            }

            $task['resort_qty'] = isset($task['resort_qty']) ? $task['resort_qty'] : $task['exec_qty'];

            if ($orderJob->tasks->sum('exec_qty') == ($orderJob->tasks->sum('resort_qty') + $task['resort_qty'])) {
                $finishedWallCell = $task['resort_wall_cell'] ?? null;
            }

            $data = [
                'EventType' => 'PUT',
                'EventInfo' => '二次分拣',
                'JobId' => $orderJob->id,
                'JobStatus' => $orderJob->state,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'ToteName' => $orderJob->tote_sn,
                'WallCell' => $orderJob->resort_wall_cell,
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];

            $orderJobResultTasks[] = [
                'JobTaskId' => $orderJobTask->id,
                'OrderId' => $orderJobTask->order_sn,
                'OrderLineId' => $orderJobTask->order_line_id,
                'OrderTaskId' => $orderJobTask->order_task_id,
                'CustOwner' => $orderJobTask->cust_owner,
                'SiteId' => $orderJobTask->site_id,
                'TaskStatus' => 'COMPLETED',
                'TaskType' => $orderJobTask->task_type,
                'TaskLocation' => $orderJobTask->task_location,
                'TaskQty' => $orderJobTask->task_qty,
                'ExecQty' => $task['exec_qty'],
                'ResortQty' => $task['resort_qty'],
                'ExecUser' => $task['exec_user'] ?? auth()->user()->name,
                'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                'ExecRobot' => null,
                'ItemNo' => $orderJobTask->item_no,
                'ExceptionCode' => $task['exception_code'] ?? '',
                'ExceptionReason' => $task['exception_reason'] ?? '',
                'ResortUserId' => auth()->user()->id,
                'ResortBatchId' => $orderJobTask->resort_batch_id,
            ];
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            $callBackFormatDatas[] = $data;
        }
        foreach ($callBackFormatDatas as $callBackFormatData) {
            try {
                list($requestData,$processed,$hybridPickingOrderJobEventLog) = $this->commonCheck($callBackFormatData);
                // 未处理过则进行回调处理
                if (!$processed) {
                    /** @var HybridPickingOrderJob $orderJob */
                    $orderJob = HybridPickingOrderJob::query()->withTrashed()->find($requestData['JobId']);

                    if (!$orderJob) { /** @phpstan-ignore-line */
                        $errorMsg = '混合拣货回调异常：作业不存在';
                        Feishu::sendNotifyText($errorMsg . $request->getContent(), Feishu::LEVEL_ERROR, [
                            Feishu::TAG_HYBRID_PICKING
                        ]);
                        $hybridPickingOrderJobEventLog->is_exception = true;
                        $hybridPickingOrderJobEventLog->exception_code = HybridPickingOrderJobEventLog::EXCEPTION_JOB_NOT_FOUND;
                        $hybridPickingOrderJobEventLog->exception_reason = $errorMsg;
                        $hybridPickingOrderJobEventLog->save();
                    } else {
                        if ($request->headers->get('Zipto-Source') == 'PDA') {
                            // 通过 PDA 完成二次分拣任务，每次只提交一个任务，走同步执行
                            HybridPickingCallbackJob::dispatchSync([
                                'hybrid_picking_order_job_id' => $orderJob->id,
                                'requestData' => $requestData,
                                'hybridPickingOrderJobEventLogId' => $hybridPickingOrderJobEventLog->id,
                            ]);
                        } else {
                            HybridPickingCallbackJob::dispatch([
                                'hybrid_picking_order_job_id' => $orderJob->id,
                                'requestData' => $requestData,
                                'hybridPickingOrderJobEventLogId' => $hybridPickingOrderJobEventLog->id,
                            ]);
                        }
                    }
                }
            } catch (LogicException $e) {
                return $this->response([], $e->getMessage(), 400);
            }
        }

        return $this->response(
            ['finished_wall_cell' => $finishedWallCell]
        );
    }
}
// @codingStandardsIgnoreEnd
