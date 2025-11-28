<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseAddressControllerTest;

use App\Warehouse;
use Tests\old\Unit\UnitTestCase;

class SetDefaultAddressTest extends UnitTestCase
{
    public function testSetDefaultAddressValidate()
    {
        $url = 'admin.warehouse-address.set-default';
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => -1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 的最小长度为 1 位', $response->json('message'));

        $warehouse = factory(Warehouse::class)->create([
            'active' => false,
        ]);
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $warehouse->id,
        ]));
        $response->assertStatus(422);
        $this->assertEquals('不能切换到已禁用仓库', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 1,
        ]));
        $response->assertStatus(200);
    }
}
