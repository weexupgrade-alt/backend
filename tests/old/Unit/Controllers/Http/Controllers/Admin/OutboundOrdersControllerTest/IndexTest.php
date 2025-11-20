<?php

namespace Http\Controllers\Admin\OutboundOrdersControllerTest;

use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\old\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndex()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.outbound-orders.index';

        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(200);

        $url = route($baseUrl, ['exportExcel' => 'zxcxc']);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $url = route($baseUrl, ['isTransport' => 'abc']);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('is transport 必须是数字', $content['message']); // @codingStandardsIgnoreLine

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->get(route($baseUrl, [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->get(route($baseUrl, [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }
}
