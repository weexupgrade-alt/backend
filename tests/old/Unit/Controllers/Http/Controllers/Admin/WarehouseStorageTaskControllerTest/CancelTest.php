<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Models\WarehouseStorageTask;
use Tests\old\Unit\UnitTestCase;

class CancelTest extends UnitTestCase
{
    public function testCancelValidate()
    {
        $url = 'admin.storage-task.cancel';
        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 的最小长度为 1 位', $response->json('message'));

        $task = factory(WarehouseStorageTask::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'id' => $task->id
        ]));
        $response->assertStatus(200);
    }
}
