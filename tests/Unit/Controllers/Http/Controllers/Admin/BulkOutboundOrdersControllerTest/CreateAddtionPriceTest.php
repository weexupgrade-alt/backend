<?php

namespace Http\Controllers\Admin\BulkOutboundOrdersControllerTest;

use Tests\Unit\UnitTestCase;

class CreateAddtionPriceTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testCreateAddtionPrice()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.bulk-outbound-orders.create-addtion-price';

        $response = $this->get(route($baseUrl, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, [
            'id' => '-1'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }
}
