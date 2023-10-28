<?php

namespace Tests\Api\Robot;

use Spatie\ArrayToXml\ArrayToXml;
use Tests\FeatureTestCase;

class RobotControllerTest extends FeatureTestCase
{
    public function setHeaders()
    {
        return [
            'HTTP_Authorization' => 'Bearer ' . config('services.robot.api_for_robot_token'),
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
        $this->mock("robotService", function ($mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([
                'Code' => 200,
                'Message' => 'JobID 0887660517_KP1016 Successfully sent to Locus',
            ]);
        });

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
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'success'], 'PutawayJobRequest'));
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
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'success'], 'PutawayJobResult'));
    }

    /**
     * orderJobResult - 成功
     * @test
     * @group Api\Robot
     */
    public function testOrderJobResultSuccess()
    {
        $data = [
            'EventType' => 'REJECT',
            'EventInfo' => 'Job with this JobId already exists',
            'JobId' => '090000043119715',
            'JobStatus' => 'COMPLETED',
            'JobDate' => '2018-05-21T00:00:00-04:00',
            'RequestId' => '2018-05-21T00:00:00-04:00',
            'LicensePlate' => 'T12345',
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
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'success'], 'OrderJobResult'));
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
        $response->assertSee('Token must be filled in.');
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
}
