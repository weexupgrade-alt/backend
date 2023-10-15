<?php

namespace App\Http\Controllers\Api\Robot;

use App\Services\Robot\RobotService;
use Illuminate\Http\Request;
use Spatie\ArrayToXml\ArrayToXml;

class RobotController extends ApiController
{
    /**
     * putawayJobRequest
     */
    public function putawayJobRequest(Request $request)
    {
        $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

        // 创建上架作业
        // TODO
        // rotobService 调用方式
        // $robot = new RobotService();
        // $robot->putawayJob($data);

        $data = ArrayToXml::convert(
            [
                'message' => 'success',
            ],
            'PutawayJobRequest'
        );
        return response($data, 200)->header('Content-Type', 'text/xml');
    }

    /**
     * putawayJobResult
     */
    public function putawayJobResult(Request $request)
    {
        $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

        // 上架作业回调
        // TODO

        $data = ArrayToXml::convert(
            [
                'message' => 'success',
            ],
            'PutawayJobResult'
        );
        return response($data, 200)->header('Content-Type', 'text/xml');
    }

    /**
     * orderJobResult
     */
    public function orderJobResult(Request $request)
    {
        $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

        // 拣货作业回调
        // TODO

        $data = ArrayToXml::convert(
            [
                'message' => 'success',
            ],
            'OrderJobResult'
        );
        return response($data, 200)->header('Content-Type', 'text/xml');
    }
}
