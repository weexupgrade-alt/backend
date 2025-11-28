<?php

namespace OutboundOrdersControllerTest;

use Tests\old\Unit\UnitTestCase;

class CheckInventoriesTest extends UnitTestCase
{
    public function testCheckInventories()
    {
        $url = 'admin.outbound-orders.check-inventories';

        $response = $this->adminSignIn()->get(route($url));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'ids 字段必须填写']);

        $response = $this->adminSignIn()->get(route($url, [
            'ids' => '123'
        ]));
        $response->assertOk();
    }
}
