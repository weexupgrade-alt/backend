<?php

namespace App\Http\Controllers\Api\Robot;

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
                'message' => 'success',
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
                'message' => 'success',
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
        $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

        // 写入回调日志
        RobotService::callBackLog($requestData, 'orderJob');

        // 拣货作业回调 TODO

        $data = ArrayToXml::convert(
            [
                'message' => 'success',
            ],
            'OrderJobResult'
        );
        return response($data, 200)->withHeaders($this->responseHeaders);
    }
}
