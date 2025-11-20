<?php

namespace OutboundOrdersControllerTest;

use Tests\old\Unit\UnitTestCase;

class SpreadBatchDeleteTest extends UnitTestCase
{
    public function testSpreadBatchDelete()
    {
        $url = 'admin/outbound-orders/spread-batch-delete';

        $response = $this->adminSignIn()->delete($url);
        $response->assertStatus(400);
        $response->assertJson(['message' => 'query state 字段必须填写']);

        $response = $this->adminSignIn()->delete($url, ['queryState' => 'zpc']);
        $response->assertStatus(422);
        $response->assertJson(['message' => '请先选择合适的状态']);
    }
}
