<?php

namespace Http\Controllers\Admin\WarehouseAddressControllerTest;

use Tests\old\Unit\UnitTestCase;

class EditTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testEdit()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.warehouse-address.edit';

        $response = $this->get(route($baseUrl, [
            'warehouse_address' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse address 必须是个整数', $content['message']);
    }
}
