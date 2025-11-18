<?php

namespace Tests\old\Unit\Services;

use App\Exceptions\LogicException;
use App\Services\Internal\Sender\SenderService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\TestCase;
use Tests\old\Traits\MockData;

class SenderServiceTest extends TestCase
{
    use WithFaker;
    use RefreshDatabase;
    use MockData;

    public function mockSenderServiceWithResponse($response = null)
    {
        if (is_null($response)) {
            $response = [new Response()];
        }
        $mock = new MockHandler($response);
        $handlerStack = HandlerStack::create($mock);
        $senderService = new SenderService();
        $this->setPrivateValue($senderService, 'client', new Client(['handler' => $handlerStack]));
        return $senderService;
    }
    /**
     * 邮件服务抛 LogicException
     * @group Unit/Services
     */
    public function testRequestFailAndThrowLogicException()
    {
        $senderService = $this->mockSenderServiceWithResponse([
        new Response(400, [], json_encode(['message' => 'error message'])),
        ]);
        $this->expectException(LogicException::class);
        $senderService->request("name", "get", "test", [], 'data', 'throw');
    }

    /**
     * 邮件服务返回null
     * @group Unit/Services
     */
    public function testRequestNullReturnSuccess()
    {
        $senderService = $this->mockSenderServiceWithResponse([
            new Response(400),
        ]);
        $result = $senderService->request("name", "get", "test", []);
        $this->assertEmpty($result);
    }
    /**
     * 邮件服务无法访问
     * @group Unit/Services
     */
    public function testSenderServiceUnreachable()
    {
        $senderService = new SenderService();
        $this->expectException(ConnectException::class);
        $senderService->request("name", "get", "test", []);
    }
    /**
     * 邮件服务发送成功
     * @group Unit/Services
     */
    public function testUserPanelGetUserInfoSuccess()
    {
        $emailData = [
            'key' => 'value',
        ];
        $resData = [
            'code' => 200,
            'message' => '调用成功'
        ];
        $senderService = $this->mockSenderServiceWithResponse([
            new Response(200, [], json_encode(['data' => $resData])),
        ]);
        $result = $senderService->email('test@example.com', 'template_id', 'reciever_Name', 'subject', $emailData);
        $this->assertEquals($resData, $result);
    }

    public function testFeishu()
    {
        $resData = [
            'code' => 200,
            'message' => '调用成功'
        ];
        $senderService = $this->mockSenderServiceWithResponse([
            new Response(200, [], json_encode(['data' => $resData])),
        ]);
        $result = $senderService->feishu([]);
        $this->assertEquals($resData, $result);
    }
}
