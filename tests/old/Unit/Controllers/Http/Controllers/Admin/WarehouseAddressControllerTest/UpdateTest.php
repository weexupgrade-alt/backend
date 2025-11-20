<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseAddressControllerTest;

use App\Warehouse;
use Tests\old\Unit\UnitTestCase;

class UpdateTest extends UnitTestCase
{
    public function testUpdateValidate()
    {
        $url = 'admin.warehouse-address.update';

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 'warehouse_address',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('手机号 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('postal code 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('州必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('city 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('street1 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
            'street1' => 'street1',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('contact name 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
            'street1' => 'street1',
            'contact_name' => 'contact_name',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('code 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
            'street1' => 'street1',
            'contact_name' => 'contact_name',
            'code' => 'code',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('active 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
            'street1' => 'street1',
            'contact_name' => 'contact_name',
            'code' => 'code',
            'active' => 'active',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('选定的 active 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
            'street1' => 'street1',
            'contact_name' => 'contact_name',
            'code' => 'code',
            'active' => true,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('gmt offset 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
            'street1' => 'street1',
            'contact_name' => 'contact_name',
            'code' => 'code',
            'active' => true,
            'gmt_offset' => 'gmt_offset',
            'currency' => 'currency',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('选定的 currency 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'warehouse_address' => 1,
        ]), [
            'phone' => 'phone',
            'postal_code' => 'postal_code',
            'state' => 'state',
            'city' => 'city',
            'street1' => 'street1',
            'contact_name' => 'contact_name',
            'code' => 'code',
            'active' => true,
            'gmt_offset' => 'gmt_offset',
            'currency' => Warehouse::CURRENCY_USD,
        ]);
        $response->assertStatus(200);
    }
}
