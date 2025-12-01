<?php

namespace Tests\old\Unit\Services;

use App\Exceptions\LogicException;
use App\Services\Internal\DataCompass\DataCompassService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\TestCase;
use Tests\old\Traits\MockData;

class DataCompassServiceTest extends TestCase
{
    use WithFaker;
    use RefreshDatabase;
    use MockData;

    public function mockWithResponse($response = null)
    {
        if (is_null($response)) {
            $response = [new Response()];
        }
        $mock = new MockHandler($response);
        $handlerStack = HandlerStack::create($mock);
        $dataCompassService = new DataCompassService();
        $this->setPrivateValue($dataCompassService, 'client', new Client(['handler' => $handlerStack]));
        return $dataCompassService;
    }

    /**
     * 服务抛 LogicException
     * @group Unit/Services-DataCompass
     */
    public function testRequestFailAndThrowLogicException()
    {
        $senderService = $this->mockWithResponse([
            new Response(400, [], json_encode(['message' => 'error message'])),
        ]);
        $this->expectException(LogicException::class);
        $senderService->request("name", "get", "test", [], 'data', 'throw');
    }

    /**
     * 服务返回null
     * @group Unit/Services-DataCompass
     */
    public function testRequestNullReturnSuccess()
    {
        $dataCompassService = $this->mockWithResponse([
            new Response(400),
        ]);
        $result = $dataCompassService->request("name", "get", "test", []);
        $this->assertEmpty($result);
    }

    /**
     * 服务无法访问
     * @group Unit/Services-DataCompass
     */
    public function testUnreachable()
    {
        $dataCompassService = new DataCompassService();
        $this->expectException(ConnectException::class);
        $dataCompassService->request("name", "get", "test", []);
    }

    /**
     * 服务成功
     * @group Unit/Services-DataCompass
     */
    public function testActivityLogListGetSuccess()
    {
        $resData = [
            'code' => 200,
            'message' => '调用成功'
        ];
        $dataCompassService = $this->mockWithResponse([
            new Response(200, [], json_encode(['data' => $resData])),
        ]);
        $result = $dataCompassService->activityLogList('commodity', 'SKU123', 'App/Commodity', 1);
        $this->assertEquals($resData, $result);
    }
}
