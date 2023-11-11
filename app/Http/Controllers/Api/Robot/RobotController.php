<?php

namespace App\Http\Controllers\Api\Robot;

use App\Models\Robot;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\RobotTote;
use App\Services\Robot\RobotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\ArrayToXml\ArrayToXml;

class RobotController extends ApiController
{
    private $responseHeaders = [
        'Content-Type' => 'text/xml'
    ];

    /**
     * putawayJobRequest
     */
    public function putawayJobRequest(Request $request)
    {
        $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

        // 写入回调日志
        RobotService::callBackLog($requestData, 'putawayJobRequest');

        // 根据车牌号查询 putawayJob

        $data = ArrayToXml::convert(
            [
                'message' => 'Success',
            ],
            'PutawayJobRequest'
        );
        return response($data, 200)->withHeaders($this->responseHeaders);
    }

    /**
     * putawayJobResult
     */
    public function putawayJobResult(Request $request)
    {
        $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

        // 写入回调日志
        RobotService::callBackLog($requestData, 'putawayJob');

        // 上架作业回调 TODO

        $data = ArrayToXml::convert(
            [
                'message' => 'Success',
            ],
            'PutawayJobResult'
        );
        return response($data, 200)->withHeaders($this->responseHeaders);
    }

    /**
     * orderJobResult
     */
    public function orderJobResult(Request $request)
    {
        $xmlData = simplexml_load_string($request->getContent());
        $rootElementName = $xmlData->getName();

        if ('OrderJobResult' != $rootElementName) {
            $data = ArrayToXml::convert(
                [
                    'message' => 'fail',
                    'errorInfo' => 'RootElement not OrderJobResult',
                ],
                'OrderJobResult'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

        $requestData = \json_decode(str_replace('{}', '""', \json_encode($xmlData)), true);

        // 写入回调日志
        RobotService::callBackLog($requestData, 'orderJob');

        // 拣货作业回调
        /** @var RobotOrderJob $orderJob */
        $orderJob = RobotOrderJob::query()->find($requestData['JobId']);
        switch ($requestData['EventType']) {
            case 'ACCEPT':
                // 作业被接受
                if (\in_array($orderJob->state, [RobotOrderJob::STATE_HOLDING, RobotOrderJob::STATE_SENDING])) {
                    DB::transaction(function () use ($orderJob) {
                        // 如果是 newHold 状态从 holding 改为 hold，否则从 sending 改为 processing
                        $orderJob->state = RobotOrderJob::STATE_HOLDING == $orderJob->state
                            ? RobotOrderJob::STATE_HOLD
                            : RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();

                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            $task->state = RobotOrderJob::STATE_HOLD == $orderJob->state
                                ? RobotOrderJobTask::STATE_HOLD
                                : RobotOrderJobTask::STATE_PROCESSING;
                            $task->save();
                        }
                    });
                }
                break;
            case 'REJECT':
                // 作业被拒绝
                if (\in_array($orderJob->state, [RobotOrderJob::STATE_HOLDING, RobotOrderJob::STATE_SENDING])) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_REJECT;
                        $orderJob->save();
                    });
                }
                break;
            case 'HOLDCOMPLETE':
                // 暂停完成
                if (RobotOrderJob::STATE_HOLDING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_HOLD;
                        $orderJob->save();

                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            $task->state = RobotOrderJobTask::STATE_HOLD;
                            $task->save();
                        }
                    });
                }
                break;
            case 'HOLDREJECT':
                // 暂停被拒绝，从 HOLDING 退回 PROCESSING
                if (RobotOrderJob::STATE_HOLDING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                    });
                }
                break;
            case 'HOLDRELEASECOMPLETE':
                // 释放暂停完成，从 HELD_RELEASING 变为 PROCESSING
                if (RobotOrderJob::STATE_HELD_RELEASING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            $task->state = RobotOrderJobTask::STATE_PROCESSING;
                            $task->save();
                        }
                    });
                }
                break;
            case 'HOLDRELEASEREJECT':
                // 释放暂停被拒绝，从 HELD_RELEASING 变为 HOLD
                if (RobotOrderJob::STATE_HELD_RELEASING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_HOLD;
                        $orderJob->save();
                    });
                }
                break;
            case 'CANCELCOMPLETE':
                // 取消完成，从 CANCELING_FROM_HOLD 变为 CANCELED
                // 或者从 CANCELING_FROM_PROCESSING 变为 CANCELED
                if (
                    \in_array(
                        $orderJob->state,
                        [RobotOrderJob::STATE_CANCELING_FROM_HOLD, RobotOrderJob::STATE_CANCELING_FROM_PROCESSING]
                    )
                ) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_CANCELED;
                        $orderJob->save();
                        /** @var RobotOrderJobTask $task */
                        foreach ($orderJob->tasks as $task) {
                            $task->state = RobotOrderJobTask::STATE_CANCELED;
                            $task->save();
                        }
                    });
                }
                break;
            case 'CANCELREJECT':
                // 取消被拒绝，从 CANCELING_FROM_HOLD 变为 HOLD
                // 或者从 CANCELING_FROM_PROCESSING 变为 PROCESSING
                if (RobotOrderJob::STATE_CANCELING_FROM_HOLD == $orderJob->state) {
                    $orderJob->state = RobotOrderJob::STATE_HOLD;
                } elseif (RobotOrderJob::STATE_CANCELING_FROM_PROCESSING == $orderJob->state) {
                    $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                }
                DB::transaction(function () use ($orderJob) {
                    $orderJob->save();
                });
                break;
            case 'UPDATECOMPLETE':
                // 更新完成，从 UPDATING 变为 PROCESSING
                if (RobotOrderJob::STATE_UPDATING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                    });
                }
                break;
            case 'UPDATEREJECT':
                // 更新完成，从 UPDATING 变为 PROCESSING
                if (RobotOrderJob::STATE_UPDATING == $orderJob->state) {
                    DB::transaction(function () use ($orderJob) {
                        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
                        $orderJob->save();
                    });
                }
                break;
            case 'TOTEINDUCT':
                // 料箱放置，判断料箱是否重复，是则通知 locus
                // 查询料箱是否正在使用
                $tote = RobotTote::query()
                    ->where('tote_sn', $requestData['ToteId'])
                    ->first();

                $robot = Robot::query()
                    ->where('robot_sn', $requestData['JobRobot'])
                    ->first();

                // 被占用且当前作业不是 single_unit 类型 则通知 locus 料箱重复
                if ($tote->occupied && !$orderJob->single_unit) {
                    $orderJob->dupTote();
                // 未占用，占用料箱
                } else {
                    DB::transaction(function () use ($orderJob, $tote, $robot) {
                        // 占用料箱
                        $tote->occupied = true;
                        $tote->save();

                        // 更新作业
                        $orderJob->robot_id = $robot->id;
                        $orderJob->tote_id = $tote->id;
                        $orderJob->tote_sn = $tote->tote_sn;
                        $orderJob->save();
                    });
                }
                break;
            case 'PICK':
                // 拣选结果，根据 ExceptionCode 判断异常进行处理
                $tasks = $requestData['JobTasks']['OrderJobResultTask'];
                // 一维数组转二维
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }
                DB::transaction(function () use ($tasks) {
                    foreach ($tasks as $task) {
                        $robotOrderJobTask = RobotOrderJobTask::query()
                            ->where('id', $task['JobTaskId'])
                            ->first();

                        // 更新 jobTask
                        $robotOrderJobTask->exec_qty = $task['ExecQty'];
                        $robotOrderJobTask->exec_user = $task['ExecUser'];
                        $robotOrderJobTask->exec_date = $task['ExecDate'];
                        $robotOrderJobTask->exec_robot = $task['ExecRobot'];

                        // 异常标记失败
                        if (
                            (!empty($task['ExceptionCode']) || !empty($task['ExceptionReason']))
                            && ($task['ExecQty'] != $robotOrderJobTask->task_qty)
                        ) {
                            !empty($task['ExceptionCode']) && $robotOrderJobTask->execption_code = $task['ExceptionCode'];
                            !empty($task['ExceptionReason']) && $robotOrderJobTask->execption_reason = $task['ExceptionCode'];
                            $robotOrderJobTask->state = RobotOrderJobTask::STATE_FAILED;
                        // 无异常
                        } else {
                            $robotOrderJobTask->state = RobotOrderJobTask::STATE_COMPLETED;
                        }
                        $robotOrderJobTask->save();
                    }
                });
                break;
            case 'PICKCOMPLETE':
                // 拣选完成结果，根据 ExceptionCode 判断异常进行处理
                $tasks = $requestData['JobTasks']['OrderJobResultTask'];
                // 一维数组转二维
                if (0 == count(array_filter($tasks, 'is_array'))) {
                    $tasks = [$tasks];
                }
                DB::transaction(function () use ($tasks, $orderJob) {
                    $exceptionCount = 0;
                    $hasToteFullException = false;
                    foreach ($tasks as $task) {
                        $robotOrderJobTask = RobotOrderJobTask::query()
                            ->where('id', $task['JobTaskId'])
                            ->first();

                        // 更新 jobTask
                        $robotOrderJobTask->exec_qty = $task['ExecQty'];
                        $robotOrderJobTask->exec_user = $task['ExecUser'];
                        $robotOrderJobTask->exec_date = $task['ExecDate'];
                        $robotOrderJobTask->exec_robot = $task['ExecRobot'];

                        // 异常标记失败
                        if (
                            (!empty($task['ExceptionCode']) || !empty($task['ExceptionReason']))
                            && ($task['ExecQty'] != $robotOrderJobTask->task_qty)
                        ) {
                            !empty($task['ExceptionCode']) && $robotOrderJobTask->execption_code = $task['ExceptionCode'];
                            !empty($task['ExceptionReason']) && $robotOrderJobTask->execption_reason = $task['ExceptionCode'];
                            $robotOrderJobTask->state = RobotOrderJobTask::STATE_FAILED;
                            $exceptionCount++;

                            // 标记 toteFull
                            if (!empty($task['ExceptionCode']) && 'TOTEFULL' == $task['ExceptionCode']) {
                                $hasToteFullException = true;
                            }

                        // 无异常
                        } else {
                            $robotOrderJobTask->state = RobotOrderJobTask::STATE_COMPLETED;
                        }
                        $robotOrderJobTask->save();
                    }
                    // 全部完成
                    if (0 == $exceptionCount) {
                        $orderJob->state = RobotOrderJob::STATE_COMPLETED;
                    // 有未完成 task
                    } else {
                        // 没有 toteFull 异常时，标记作业失败
                        !$hasToteFullException && $orderJob->state = RobotOrderJob::STATE_FAILED;
                    }
                    $orderJob->save();

                    // 作业结束释放 single 类型作业对应的料篮
                    if ($orderJob->single_unit) {
                        $orderJob->tote->occupied = false;
                        $orderJob->tote->save();
                    }
                });
                break;
            case 'TOTEMOVE':
                // 料箱移动更新料箱当前所在的机器人
                $robot = Robot::query()
                    ->where('robot_sn', $requestData['JobRobot'])
                    ->first();

                DB::transaction(function () use ($orderJob, $robot) {
                    // 更新作业
                    $orderJob->robot_id = $robot->id;
                    $orderJob->save();
                });
                break;
            default:
                break;
        }

        $data = ArrayToXml::convert(
            [
                'message' => 'Success',
            ],
            'OrderJobResult'
        );
        return response($data, 200)->withHeaders($this->responseHeaders);
    }
}
