<?php

namespace Tests\old\Api\Robot;

use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotUser;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;
use Tests\old\FeatureTestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class RobotControllerTest extends FeatureTestCase
{
    public function setHeaders()
    {
        $robotUserId = 'locusServer-1';
        $token = JWTAuth::fromUser(new RobotUser($robotUserId));
        Cache::put("robot_access_token:$robotUserId", $token, \now()->addHours(8));

        return [
            'HTTP_Authorization' => 'Bearer ' . $token,
            'CONTENT_TYPE' => 'application/xml'
        ];
    }

    /**
     * putawayJobRequest - 成功
     * @test
     * @group Api\Robot
     */
    public function testPutawayJobRequestSuccess()
    {
        $data = [
            'LicensePlate' => 'T12345',
            'RequestDate' => '2019-08-12T13:23:06-04:00',
            'RequestRobot' => 'P3-2047',
            'RequestUser' => 'LOCUSUSER001',
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobRequest');

        $response = $this->call(
            'POST',
            route('api.robot.putawayJobRequest'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        $response->assertStatus(200);

        $result = $response->getContent();
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'PutawayJobRequest'));
    }

    /**
     * putawayJobResult - 成功
     * @test
     * @group Api\Robot
     */
    public function testPutawayJobResultSuccess()
    {
        $data = [
            'EventType' => 'ACCEPT',
            'LicensePlate' => 'T12345',
            'RequestId' => '0000000001',
            'JobId' => '0000000001',
            'JobDate' => '2019-08-12T13:23:09-04:00',
            'JobStatus' => 'COMPLETED',
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $response = $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        $response->assertStatus(200);

        $result = $response->getContent();
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'PutawayJobResult'));

        // 断言日志是否插入成功
        $log = RobotEventLog::query()->where('jobable_id', $data['JobId'])->first();
        $this->assertEquals('putawayJob', $log->jobable_type);
        $this->assertEquals($data['EventType'], $log->event_name);
        $this->assertEquals('LOCUS', $log->originator);
    }

    /**
     * orderJobResult - 成功
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultSuccess()
    {
        $data = [
            'EventType' => 'TESTEVENT',
            'EventInfo' => 'Job with this JobId already exists',
            'JobId' => '090000043119715',
            'JobStatus' => 'COMPLETED',
            'JobDate' => '2018-05-21T00:00:00-04:00',
            'RequestId' => '641217727D75257AE053419CD40A1C2C',
        ];
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        $response->assertStatus(200);

        $result = $response->getContent();
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

        // 断言日志是否插入成功
        $log = RobotEventLog::query()->where('jobable_id', $data['JobId'])->first();
        $this->assertEquals('orderJob', $log->jobable_type);
        $this->assertEquals($data['EventType'], $log->event_name);
        $this->assertEquals('LOCUS', $log->originator);
        $this->assertEquals(true, $log->is_exception);
        $this->assertEquals(RobotEventLog::EXCEPTION_JOB_NOT_FOUND, $log->exception_code);
        $this->assertEquals('机器人 orderJobResult 回调异常：作业不存在', $log->exception_reason);

        // 测试重复回调
        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );
        $response->assertStatus(200);

        $processed = RobotEventLog::query()
        ->where('jobable_type', RobotOrderJob::class)
        ->where('jobable_id', $data['JobId'])
        ->where('request_id', $data['RequestId'])
        ->where('event_name', $data['EventType'])
        ->whereJsonContains('meta->remark', '回调已处理，跳过。')
        ->exists();

        $this->assertTrue($processed);
    }

    /**
     * orderJobResult - 失败
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultFail()
    {
        $data = [
            'EventType' => 'REJECT',
            'EventInfo' => 'Job with this JobId already exists',
            'JobId' => '090000043119715',
            'JobStatus' => 'COMPLETED',
            'JobDate' => '2018-05-21T00:00:00-04:00',
            'RequestId' => '641217727D75257AE053419CD40A1C2C',
        ];
        $xmlData = ArrayToXml::convert($data, 'OrderJobResultxxx');

        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        $response->assertStatus(422);
        $result = $response->getContent();
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Fail', 'errorInfo' => 'RootElement not OrderJobResult'], 'OrderJobResult'));
    }

    /**
     * orderJobResult - 不是有效的 xml 格式 - 失败
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultNotXmlFail()
    {
        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            '[]'
        );
        $response->assertStatus(422);
        $result = $response->getContent();
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Fail', 'errorInfo' => 'Not effective XML data'], 'OrderJobResult'));
    }

    /**
     * orderJobResult 不传 token 鉴权失败
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultWithOutTokenAuthFail()
    {
        $data = [
            'key' => 'value'
        ];
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            [],
            $xmlData
        );
        $response->assertStatus(422);
        $response->assertSee('Authorization is empty.');
    }

    /**
     * orderJobResult token 已过期 - 鉴权失败
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultTokenExpiredFail()
    {
        $data = [
            'key' => 'value'
        ];
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            [
                'HTTP_Authorization' => 'Bearer dsfsdf234k2jlkjlk',
                'CONTENT_TYPE' => 'application/xml'
            ],
            $xmlData
        );
        $response->assertStatus(422);
        $response->assertSee('The token is expired.');
    }

    /**
     * orderJobResult token 不匹配 - 鉴权失败
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultTokenNotMatchedFail()
    {
        $data = [
            'key' => 'value'
        ];
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
        $headers = $this->setHeaders();
        $headers['HTTP_Authorization'] = 'Bearer dsfsdf234k2jlkjlk';

        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $headers,
            $xmlData
        );
        $response->assertStatus(422);
        $response->assertSee('The token is not matched.');
    }

    /**
     * orderJobResult token 类型不是 Bearer 鉴权失败
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultTokenIsNotBearerAuthFail()
    {
        $data = [
            'key' => 'value'
        ];
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            [
                'HTTP_Authorization' => 'Basic sfsljsdklfjslk23432$##',
                'CONTENT_TYPE' => 'application/xml'
            ],
            $xmlData
        );
        $response->assertStatus(422);
        $response->assertSee('Supports Bearer token authentication only, please check.');
    }

    /**
     * alive 服务是否正常 - 成功
     * @test
     * @group Api\Robot
     */
    public function testRobotAliveSuccess()
    {
        $response = $this->get(route('api.robot.alive'));
        $response->assertStatus(200);
        $this->assertEquals("It's OK!", $response->getContent());
    }
}
