<?php

namespace Http\Controllers\Admin\UserStatementsController;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

class GetUserIdFromOrderIdTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testGetUserIdFromOrderIdTest()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.user-statements.get-user-id-from-order-id';

        $order = factory(OutboundOrder::class)->create();
        $response = $this->get(route($baseUrl, [
            'id' => $order->orderId,
        ]));
        $response->assertOk();
    }
}
