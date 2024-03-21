<?php

namespace Http\Controllers\Admin\BulkOutboundOrdersControllerTest;

use Tests\Unit\UnitTestCase;

class PrintSubBoxListTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testPrintSubBoxList()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.bulk-outbound-orders.print-subbox-list';

        $response = $this->get(route($baseUrl, [
            'id' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, [
            'id' => '-1',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->get(route($baseUrl, [
            'id' => '99999999',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('对应订单不存在', $content['message']);
    }
}
