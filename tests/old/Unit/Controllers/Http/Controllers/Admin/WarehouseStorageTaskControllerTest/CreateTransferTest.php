<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Commodity;
use App\WarehouseStorage;
use Tests\old\Unit\UnitTestCase;

class CreateTransferTest extends UnitTestCase
{
    public function testCreateTransferValidate()
    {
        $url = 'admin.storage-task.create-transfer';
        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('ids 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'ids' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'ids' => '123,asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $storage1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => factory(Commodity::class)->create()->id
        ]);
        $storage2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => factory(Commodity::class)->create()->id
        ]);
        $response = $this->adminSignIn()->post(route($url, [
            'ids' => $storage1->id . ',' . $storage2->id
        ]));
        $response->assertStatus(422);
    }
}
