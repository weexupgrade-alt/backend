<?php

namespace App\Http\Controllers\Api\Robot;

use App\Services\Robot\RobotPutawayService;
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

        // 创建上架作业 TODO
        $robotPutawayService = new RobotPutawayService();
        $putawayData = [
            // 根据 reqeustData 构造 putawayData
        ];
        $robotPutawayService->new($putawayData);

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
        // $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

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
        // $requestData = \json_decode(\json_encode(simplexml_load_string($request->getContent())), true);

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
