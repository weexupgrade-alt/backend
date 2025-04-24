<?php

namespace App\Http\Controllers\Api\Robot;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Robot\OrderJob\RobotOrderJobCallbackJob;
use App\Jobs\Robot\PutawayJob\RobotPutawayJobCallbackJob;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotPutawayJob;
use App\Services\External\Robot\RobotService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Request;
use Spatie\ArrayToXml\ArrayToXml;

class RobotController extends ApiController
{
    private $responseHeaders = [
        'Content-Type' => 'text/xml'
    ];

    protected function commonCheck(Request $request, $type)
    {
        try {
            $xmlData = simplexml_load_string($request->getContent());
            if (!$xmlData) {
                throw new LogicException(Helper::trans('robot.common-check.not-effective-xml-data'));
            }
        } catch (\Throwable $th) {
            Feishu::sendNotifyText("机器人 {$type} 回调异常：body 不是有效的 xml 数据" . \PHP_EOL . $request->getContent(), Feishu::LEVEL_ERROR, [
                Feishu::TAG_ROBOT
            ]);
            throw new LogicException(Helper::trans('robot.common-check.not-effective-xml-data'));
        }

        $rootElementName = $xmlData->getName();

        if ($type != $rootElementName) {
            Feishu::sendNotifyText("机器人 {$type} 回调异常：RootElement not {$type}。" . \PHP_EOL . $request->getContent(), Feishu::LEVEL_ERROR, [
                Feishu::TAG_ROBOT
            ]);
            throw new LogicException(Helper::trans('robot.common-check.root-element-not-type', ['type' => $type]));
        }

        $requestData = \json_decode(str_replace('{}', '""', \json_encode($xmlData)), true);

        $jobClass = $type == 'OrderJobResult' ? RobotOrderJob::class : RobotPutawayJob::class;

        // 同一个 requestId 的回调是否已处理
        $processed = false;
        if (isset($requestData['RequestId'])) {
            $processed = RobotEventLog::query()
            ->where('jobable_type', $jobClass)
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
        $eventResult = $jobClass::$callbackEventsMap[$requestData['EventType']] ?? '';

        $checkType = $type == 'OrderJobResult' ? 'PICK' : 'PUT';
        $subTask = $type == 'OrderJobResult' ? 'OrderJobResultTask' : 'PutawayJobResultTask';
        if ($requestData['EventType'] == $checkType) {
            $tasks = $requestData['JobTasks'][$subTask];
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
                $array = $exceptions->toArray();
                $requestData['IsException'] = true;
                $requestData['ExceptionCode'] = join(',', array_column($array, 'ExceptionCode'));
                $requestData['ExceptionReason'] = join(',', array_column($array, 'ExceptionReason'));
            }
        }

        /** @var RobotEventLog $robotEventLog */
        $robotEventLog = RobotService::callBackLog($requestData, $jobClass, $eventResult);

        return [$requestData,$processed,$robotEventLog];
    }

    /**
     * putawayJobRequest
     */
    public function putawayJobRequest(Request $request)
    {
        $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

        // 写入回调日志
        RobotService::callBackLog($requestData, RobotPutawayJob::class);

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
        try {
            list($requestData,$processed,$robotEventLog) = $this->commonCheck($request, 'PutawayJobResult');
            // 未处理过则进行回调处理
            if (!$processed) {
                if (RobotPutawayJob::where('id', $requestData['JobId'])->withTrashed()->exists()) {
                    RobotPutawayJobCallbackJob::dispatch($requestData)->onQueue('robot');
                } else {
                    Feishu::sendNotifyText("机器人 putawayJobResult 回调异常：作业不存在" . $request->getContent(), Feishu::LEVEL_ERROR, [
                        Feishu::TAG_ROBOT
                    ]);
                }
            }
        } catch (LogicException $e) {
            $data = ArrayToXml::convert(
                [
                    'message' => 'Fail',
                    'errorInfo' => $e->getMessage(),
                ],
                'PutawayJobResult'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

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
        try {
            list($requestData,$processed,$robotEventLog) = $this->commonCheck($request, 'OrderJobResult');
            // 未处理过则进行回调处理
            if (!$processed) {
               /** @var RobotOrderJob $orderJob */
                $orderJob = RobotOrderJob::query()->withTrashed()->find($requestData['JobId']);

                if (!$orderJob) { /** @phpstan-ignore-line */
                    $errorMsg = '机器人 orderJobResult 回调异常：作业不存在';
                    Feishu::sendNotifyText($errorMsg . $request->getContent(), Feishu::LEVEL_ERROR, [
                        Feishu::TAG_ROBOT
                    ]);
                    $robotEventLog->is_exception = true;
                    $robotEventLog->exception_code = RobotEventLog::EXCEPTION_JOB_NOT_FOUND;
                    $robotEventLog->exception_reason = $errorMsg;
                    $robotEventLog->save();
                } else {
                    RobotOrderJobCallbackJob::dispatch([
                        'robot_order_job_id' => $orderJob->id,
                        'requestData' => $requestData,
                        'robotEventLogId' => $robotEventLog->id,
                    ]);
                }
            }
        } catch (LogicException $e) {
            $data = ArrayToXml::convert(
                [
                    'message' => 'Fail',
                    'errorInfo' => $e->getMessage(),
                ],
                'OrderJobResult'
            );
            return response($data, 422)->withHeaders($this->responseHeaders);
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
