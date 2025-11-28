<?php

namespace Tests\old\Api\Robot;

use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;
use Tests\old\FeatureTestCase;

class LoginControllerTest extends FeatureTestCase
{
    public function setHeaders()
    {
        return [
            'HTTP_Authorization' => 'Basic ' . config('services.robot.api_for_robot_token'),
            'CONTENT_TYPE' => 'application/xml'
        ];
    }

    /**
     * login - 成功
     * @test
     * @group Api\Robot
     */
    public function testLoginSuccess()
    {
        $response = $this->call(
            'POST',
            route('api.robot.login'),
            [],
            [],
            [],
            $this->setHeaders()
        );

        $response->assertStatus(200);
        $token = Cache::get("robot_access_token:locusServer-1");
        $result = $response->getContent();
        $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['Token' => $token, 'Expiry' => 480], 'ZiptoResp'));
    }

    /**
     * login 不传 token 鉴权失败
     * @test
     * @group Api\Robot
     */
    public function testLoginWithOutTokenAuthFail()
    {
        $data = [
            'key' => 'value'
        ];
        $xmlData = ArrayToXml::convert($data, 'Login');

        $response = $this->call(
            'POST',
            route('api.robot.login'),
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
     * login token 不匹配 - 鉴权失败
     * @test
     * @group Api\Robot
     */
    public function testLoginTokenNotMatchFail()
    {
        $response = $this->call(
            'POST',
            route('api.robot.login'),
            [],
            [],
            [],
            [
                'HTTP_Authorization' => 'Basic dsfsdf234k2jlkjlk',
                'CONTENT_TYPE' => 'application/xml'
            ],
        );
        $response->assertStatus(422);
        $response->assertSee('The Basic token is not matched.');
    }

    /**
     * login token 类型不是 Bearer 鉴权失败
     * @test
     * @group Api\Robot
     */
    public function testLoginTokenIsNotBearerAuthFail()
    {
        $response = $this->call(
            'POST',
            route('api.robot.login'),
            [],
            [],
            [],
            [
                'HTTP_Authorization' => 'Bearer sfsljsdklfjslk23432$##',
                'CONTENT_TYPE' => 'application/xml'
            ]
        );
        $response->assertStatus(422);
        $response->assertSee('Supports Basic token authentication only, please check.');
    }
}
