<?php

namespace Http\Controllers\Admin\UsersControllerController;

use Tests\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndexTest()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.users.index';

        $url = route($baseUrl, [
            'currency' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 currency 是无效的', $content['message']);

        $url = route($baseUrl, [
            'userId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'userId' => '1',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 的最小长度为 80000 位', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $url = route($baseUrl, [
                'queryDateRange' => $key
            ]);
            $resposne = $this->get($url);
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }
}
