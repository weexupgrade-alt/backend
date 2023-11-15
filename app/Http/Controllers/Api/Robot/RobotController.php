<?php

namespace App\Http\Controllers\Api\Robot;

use App\Jobs\Robot\OrderJob\RobotOrderJobCallbackJob;
use App\Models\RobotOrderJob;
use App\Services\Robot\RobotService;
use Illuminate\Http\Request;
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

        /** @var RobotOrderJob $orderJob */
        $orderJob = RobotOrderJob::query()->find($requestData['JobId']);
        if ($orderJob) {/** @phpstan-ignore-line */
            RobotOrderJobCallbackJob::dispatch([
                'robot_order_job_id' => $orderJob->id,
                'requestData' => $requestData,
            ]);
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
