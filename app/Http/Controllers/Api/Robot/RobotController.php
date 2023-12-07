<?php

namespace App\Http\Controllers\Api\Robot;

use Illuminate\Http\Request;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotPutawayJob;
use Spatie\ArrayToXml\ArrayToXml;
use App\Services\Robot\RobotService;
use App\Jobs\Robot\OrderJob\RobotOrderJobCallbackJob;
use App\Jobs\Robot\PutawayJob\RobotPutawayJobCallbackJob;
use App\Services\Notify\Feishu;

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
        $eventResult = RobotPutawayJob::$callbackEventsMap[$requestData['EventType']] ?? '';
        if ($requestData['EventType'] == 'PUT') {
            $tasks = $requestData['JobTasks']['PutawayJobTask'];
            if (0 == count(array_filter($tasks, 'is_array'))) {
                $tasks = [$tasks];
            }
            $reasons = collect($tasks)->map(function ($item) {
                return $item['ExceptionReason'] ?? null;
            })->toArray();
            // PUT 任务没有正常完成，带有异常原因，直接显示
            $eventResult = join(',', $reasons);
        }
        RobotService::callBackLog($requestData, 'putawayJob', $eventResult);

        if (RobotPutawayJob::where('id', $requestData['JobId'])->withTrashed()->exists()) {
            RobotPutawayJobCallbackJob::dispatch($requestData)->onQueue('robot');
        } else {
            Feishu::sendNotifyText("机器人 putawayJobResult 回调异常：作业不存在" . $request->getContent());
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

            Feishu::sendNotifyText("机器人 orderJobResult 回调异常：RootElement not OrderJobResult。" . $request->getContent());
            return response($data, 422)->withHeaders($this->responseHeaders);
        }

        $requestData = \json_decode(str_replace('{}', '""', \json_encode($xmlData)), true);

        // 同一个 requestId 的回调是否已处理
        $processed = false;
        if (isset($requestData['RequestId'])) {
            $processed = RobotEventLog::query()
            ->where('jobable_type', RobotOrderJob::class)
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
        $eventResult = RobotOrderJob::$callbackEventsMap[$requestData['EventType']] ?? '';
        /** @var RobotEventLog $robotEventLog */
        $robotEventLog = RobotService::callBackLog($requestData, 'orderJob', $eventResult);

        // 未处理过则进行回调处理
        if (!$processed) {
            /** @var RobotOrderJob $orderJob */
            $orderJob = RobotOrderJob::query()->withTrashed()->find($requestData['JobId']);

            if (!$orderJob) { /** @phpstan-ignore-line */
                $errorMsg = '机器人 orderJobResult 回调异常：作业不存在';
                Feishu::sendNotifyText($errorMsg . $request->getContent());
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

        $data = ArrayToXml::convert(
            [
                'message' => 'Success',
            ],
            'OrderJobResult'
        );
        return response($data, 200)->withHeaders($this->responseHeaders);
    }
}
