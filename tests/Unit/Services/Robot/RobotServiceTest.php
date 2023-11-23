<?php

namespace Tests\Unit\Services\Robot;

use App\Exceptions\LogicException;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Services\Robot\RobotService;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Spatie\ArrayToXml\ArrayToXml;

class RobotServiceTest extends TestCase
{
    use WithFaker;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    public function mockRobotServerWithResponse($response = null)
    {
        if (is_null($response)) {
            $response = [new Response()];
        }
        // 创建 MockHandler 来模拟 HTTP 响应
        $mock = new MockHandler($response);

        $handlerStack = HandlerStack::create($mock);
        Config::set('services.robot.server_uri', 'http://example.com');
        $client = new Client([
            'base_uri' => config('services.robot.server_uri'),
            'Accept'        => 'text/xml',
            'Content-type'  => 'application/xml',
            'handler' => $handlerStack,
        ]);

        $robotService = new RobotService($client);
        return $robotService;
    }

    /**
     * request 成功
     * @test
     * @group Unit/Services
     */
    public function testRequestSuccess()
    {
        $robotService = $this->mockRobotServerWithResponse([
            new Response(200, [], ArrayToXml::convert(['key' => 'value'])),
        ]);
        $result = $robotService->request('makeJob', 'POST', 'makePickJob', ['x' => 'y'], 'root', 'Basic');
        unset($result['RequestId']);
        $this->assertEquals(['key' => 'value'], $result);
    }

    /**
     * request with Bearer 成功
     * @test
     * @group Unit/Services
     */
    public function testRequestWithBearerSuccess()
    {
        Cache::put('robot_access_token', 'randomStr', 480);
        $robotService = $this->mockRobotServerWithResponse([
            new Response(200, [], ArrayToXml::convert(['key' => 'value'])),
        ]);
        $result = $robotService->request('makeJob', 'POST', 'makePickJob', ['x' => 'y'], 'root');
        unset($result['RequestId']);
        $this->assertEquals(['key' => 'value'], $result);
    }

    /**
     * 走默认 client 设置 成功
     * @test
     * @group Unit/Services
     */
    public function testDefaultClientConfigSuccess()
    {
        $robotService = new RobotService();
        $this->assertEquals('App\Services\Robot\RobotService', \get_class($robotService));
    }

    /**
     * 机器人服务抛出 LogicException
     * @group Unit/Services
     */
    public function testRequestFailAndThrowLogicException()
    {
        $robotService = $this->mockRobotServerWithResponse([
            new Response(500, [], ArrayToXml::convert(['message' => 'error message'])),
        ]);
        $this->expectException(LogicException::class);
        $robotService->request("name", "GET", "test", []);
    }

    /**
     * 机器人服务抛出 ClientException
     * 捕获 ClientException 最终抛出 LogicException，方便统一处理
     * @group Unit/Services
     */
    public function testRequestFailAndThrowClientException()
    {
        $robotService = $this->mockRobotServerWithResponse([
            new Response(401, [], ArrayToXml::convert(['message' => '401 Unauthorized'])),
        ]);
        $this->expectException(LogicException::class);
        $result = $robotService->request("name", "GET", "test", []);
        $this->assertEquals(['message' => '401 Unauthorized'], $result);
    }

    /**
     * 机器人服务抛出 ConnectException
     * 捕获 ConnectException 最终抛出 LogicException，方便统一处理
     * @group Unit/Services
     */
    public function testRequestFailAndThrowConnectException()
    {
        $robotService = new RobotService();
        $this->expectException(LogicException::class);
        $result = $robotService->request("name", "GET", "test", []);
        $this->assertEquals(['message' => '401 Unauthorized'], $result);
    }

    /**
     * getAccessToken 成功
     * @test
     * @group Unit/Services
     */
    public function testGetAccessTokenSuccess()
    {
        $mockData = [
            'Token' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJ1bmlxdWVfbmFtZSI6IlVMSU5DTlhUSU9OIiwibmJmIjoxNTc4NTE0MjIwLCJleHAiOjE1Nzg1NDMwMjAsImlhdCI6MTU3ODUxNDIyMH0.BXJ9UKPybHoyKovsw-WcTiXKC_El9c2Kew8kFh2sMU0',
            'Expiry' => 480,
        ];

        $robotService = $this->mockRobotServerWithResponse([
            new Response(200, [], ArrayToXml::convert($mockData, 'LocResp')),
        ]);
        $result = $robotService->getAccessToken();
        $this->assertEquals($mockData['Token'], $result);
    }

    /**
     * orderJob 成功
     * @test
     * @group Unit/Services
     */
    public function testOrderJobSuccess()
    {
        $mockData = [
            'Code' => 200,
            'Message' => 'JobID 0887660517_KP1016 Successfully sent to Locus',
        ];

        Cache::put('robot_access_token', 'randomStr', 480);

        $robotService = $this->mockRobotServerWithResponse([
            new Response(200, [], ArrayToXml::convert($mockData, 'LocResp')),
        ]);

        $xml = '<?xml version="1.0" encoding="utf-8"?>
        <OrderJob>
        <EventType>NEW</EventType>
        <JobId>090000043119715</JobId>
        <JobDate>2018-05-14T05:48:07</JobDate>
        <JobPriority>3</JobPriority>
        <JobPriorityGroup>3</JobPriorityGroup>
        <RequestId>641217727D75257AE053419CD40A1C2C</RequestId>
        <SingleUnit>false</SingleUnit>
        <JobTasks>
        <OrderJobTask>
        <JobTaskId>902123101</JobTaskId>
        <OrderId>82709683</OrderId>
        <OrderLineId>1</OrderLineId>
        <OrderTaskId>177571404</OrderTaskId>
        <CustOwner>XYZCOMPANY</CustOwner>
        <SiteId>XYZ0029</SiteId>
        <TaskType>PICK</TaskType>
        <TaskSequence>0</TaskSequence>
        <TaskSubSequence>0</TaskSubSequence>
        <TaskTravelPriority>0</TaskTravelPriority>
        <TaskLocation>L090112E</TaskLocation>
        <TaskZone>L</TaskZone>
        <TaskWorkArea>L02</TaskWorkArea>
        <TaskQty>1</TaskQty>
        <ItemNo>8175101</ItemNo>
        <ItemUPC>410010006266</ItemUPC>
        <ItemDesc>Black Dress Shoe Wingtip</ItemDesc>
        <ItemStyle>SHOE</ItemStyle>
        <ItemColor>Black</ItemColor>
        <ItemSize>13</ItemSize>
        <ItemLength>14</ItemLength>
        <ItemWidth>8</ItemWidth>
        <ItemHeight>6</ItemHeight>
        <ItemWeight>1.7</ItemWeight>
        <ItemImageUrl>http://XYZCOMPANY.com/images/8175101.jpg</ItemImageUrl>
        <Custom1 />
        <Custom2 />
        <Custom3 />
        <Custom4 />
        <Custom5 />
        <Custom6 />
        <Custom7 />
        <Custom8 />
        <Custom9 />
        <Custom10 />
        </OrderJobTask>
        <OrderJobTask>
        <JobTaskId>902123102</JobTaskId>
        <OrderId>82709683</OrderId>
        <OrderLineId>2</OrderLineId>
        <OrderTaskId>177571405</OrderTaskId>
        <CustOwner>XYZCOMPANY</CustOwner>
        <SiteId>XYZ0029</SiteId>
        <TaskType>PICK</TaskType>
        <TaskSequence>0</TaskSequence>
        <TaskSubSequence>0</TaskSubSequence>
        <TaskTravelPriority>0</TaskTravelPriority>
        <TaskLocation>L06023C</TaskLocation>
        <TaskZone>L</TaskZone>
        <TaskWorkArea>L01</TaskWorkArea>
        <TaskQty>1</TaskQty>
        <ItemNo>8245156</ItemNo>
        <ItemUPC>410120003489</ItemUPC>
        <ItemDesc>Crew Neck Short Sleeve T-Shirt</ItemDesc>
        <ItemStyle>Apparel</ItemStyle>
        <ItemColor>White</ItemColor>
        <ItemSize>XL</ItemSize>
        <ItemLength>6</ItemLength>
        <ItemWidth>5</ItemWidth>
        <ItemHeight>1.3</ItemHeight>
        <ItemWeight>0.75</ItemWeight>
        <ItemImageUrl>http://XYZCOMPANY.com/images/8245156.jpg</ItemImageUrl>
        <Custom1 />
        <Custom2 />
        <Custom3 />
        <Custom4 />
        <Custom5 />
        <Custom6 />
        <Custom7 />
        <Custom8 />
        <Custom9 />
        <Custom10 />
        <LotNo />
        <SerialNo />
        </OrderJobTask>
        <OrderJobTask>
        <JobTaskId>902123103</JobTaskId>
        <OrderId>82709683</OrderId>
        <OrderLineId>0</OrderLineId>
        <CustOwner>XYZCOMPANY</CustOwner>
        <TaskType>PACK</TaskType>
        <TaskLocation>PACK003</TaskLocation>
        </OrderJobTask>
        </JobTasks>
        </OrderJob>';

        $data = \json_decode(\json_encode(simplexml_load_string($xml)), true);
        $result = $robotService->orderJob($data);
        unset($result['RequestId']);
        $this->assertEquals($mockData, $result);
    }

    /**
     * putawayJob 成功
     * @test
     * @group Unit/Services
     */
    public function testPutawayJobSuccess()
    {
        $mockData = [
            'Code' => 200,
            'Message' => 'JobID 0887660517_KP1016 Successfully sent to Locus',
        ];

        Cache::put('robot_access_token', 'randomStr', 480);

        $robotService = $this->mockRobotServerWithResponse([
            new Response(200, [], ArrayToXml::convert($mockData, 'LocResp')),
        ]);

        $xml = '<?xml version="1.0" encoding="utf-8"?>
        <PutawayJob>
        <EventType>NEW</EventType>
        <LicensePlate>T12345</LicensePlate>
        <RequestId>0000000001</RequestId>
        <JobId>123456789</JobId>
        <JobDate>2019-08-12T13:23:06-04:00</JobDate>
        <JobPriority>5</JobPriority>
        <JobTasks>
        <PutawayJobTask>
        <JobTaskId>1</JobTaskId>
        <EventAction>NEW</EventAction>
        <InnerLicensePlate />
        <OrderId>PO-123456</OrderId>
        <OrderLineId>5</OrderLineId><OrderTaskId>100001</OrderTaskId>
        <OrderType>PO</OrderType>
        <CustOwner>ABC</CustOwner>
        <SiteId>WH001</SiteId>
        <TaskType>PUT</TaskType>
        <TaskLocation>M011051A</TaskLocation>
        <TaskZone>M</TaskZone>
        <TaskWorkArea>M01</TaskWorkArea>
        <TaskQty>24</TaskQty>
        <ItemNo>30879</ItemNo>
        <ItemUPC>123456789012</ItemUPC>
        <ItemUPC>789012345678</ItemUPC>
        <ItemDesc>Large T-Shirt</ItemDesc>
        <ItemStyle>000189</ItemStyle>
        <ItemColor>RED</ItemColor>
        <ItemSize>L</ItemSize>
        <ItemLength>8.55</ItemLength>
        <ItemWidth>15.85</ItemWidth>
        <ItemHeight>1.00</ItemHeight>
        <ItemWeight>0.50</ItemWeight>
        <ItemImageUrl>https://images.abc.com/30879.jpg</ItemImageUrl>
        <LotNo />
        <SerialNo />
        <Custom1>A</Custom1>
        <Custom2>B</Custom2>
        </PutawayJobTask>
        <PutawayJobTask>
        <JobTaskId>0</JobTaskId>
        <EventAction>NEW</EventAction>
        <CustOwner>ABC</CustOwner>
        <SiteId>WH001</SiteId>
        <TaskType>PUTDROP</TaskType>
        <TaskLocation>PUT001</TaskLocation>
        </PutawayJobTask>
        </JobTasks>
        </PutawayJob>';

        $data = \json_decode(\json_encode(simplexml_load_string($xml)), true);
        $result = $robotService->putawayJob($data);
        unset($result['RequestId']);
        $this->assertEquals($mockData, $result);

        // 断言日志是否插入成功
        $log = RobotEventLog::query()->where('jobable_id', $data['JobId'])->first();
        $this->assertEquals(RobotPutawayJob::class, $log->jobable_type);
        $this->assertEquals($data['EventType'], $log->event_name);
        $this->assertEquals('ZIPTO', $log->originator);
    }
}
