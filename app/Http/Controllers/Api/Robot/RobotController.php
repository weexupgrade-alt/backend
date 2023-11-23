<?php

namespace App\Http\Controllers\Api\Robot;

use App\BackendTask;
use Illuminate\Http\Request;
use App\Models\RobotOrderJob;
use App\Models\RobotPutawayJob;
use Spatie\ArrayToXml\ArrayToXml;
use App\Models\RobotPutawayJobTask;
use App\Services\Robot\RobotService;
use App\Jobs\Robot\OrderJob\RobotOrderJobCallbackJob;
use App\Models\RobotEventLog;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobComplete;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobComplete;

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
        $jobId = $requestData['JobId'];
        switch ($requestData['EventType']) {
            case 'ACCEPT':
            case 'UPDATECOMPLETE':
                RobotPutawayJob::jobUpdated($jobId, 'accept');
                break;
            case 'CANCELCOMPLETE':
                RobotPutawayJob::jobUpdated($jobId, 'cancel');
                break;
            case 'PUTINDUCT':
                RobotPutawayJob::jobUpdated($jobId, 'process');
                break;
            case 'UPDATEREJECT':
            case 'CANCELREJECT':
                $triggerEvent = false;
                RobotPutawayJob::jobRejected($jobId, $requestData['EventInfo'], $triggerEvent);
                break;
            case 'REJECT':
                $triggerEvent = true;
                RobotPutawayJob::jobRejected($jobId, $requestData['EventInfo'], $triggerEvent);
                break;
            case 'PUTMOVE':
                RobotPutawayJob::jobMoved($jobId, $requestData['JobRobot']);
                break;
            case 'PUT':
                foreach ($requestData['JobTasks'] as $task) {
                    RobotPutawayJobTask::taskPutted($task);
                }
                break;
            case 'PUTCOMPLETE':
                $job = RobotPutawayJob::find($jobId);
                $btask = null;
                if ($job->source_type == RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY) {
                    $btask = BTaskRobotWarehouseEntryPutawayJobComplete::makeNew([$job->id], $job->adminUser);
                }
                if ($job->source_type == RobotPutawayJob::SOURCE_TYPE_TRANSFER) {
                    $btask = BTaskRobotTransferPutawayJobComplete::makeNew([$job->id], $job->adminUser);
                }
                $btask->dispatch('robot');
                break;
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
        RobotService::callBackLog($requestData, 'orderJob');

        // 未处理过则进行回调处理
        if (!$processed) {
            /** @var RobotOrderJob $orderJob */
            $orderJob = RobotOrderJob::query()->withTrashed()->find($requestData['JobId']);
            if ($orderJob) {/** @phpstan-ignore-line */
                RobotOrderJobCallbackJob::dispatch([
                    'robot_order_job_id' => $orderJob->id,
                    'requestData' => $requestData,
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
