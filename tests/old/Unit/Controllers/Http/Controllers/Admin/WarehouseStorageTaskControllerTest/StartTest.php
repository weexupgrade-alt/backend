<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Models\WarehouseStorageTask;
use Tests\old\Unit\UnitTestCase;

class StartTest extends UnitTestCase
{
    public function testStartValidate()
    {
        $url = 'admin.storage-task.start';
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

        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_DRAFT
        ]);
        $response = $this->adminSignIn()->post(route($url, [
            'id' => $task->id,
        ]));
        $response->assertStatus(422);
    }
}
