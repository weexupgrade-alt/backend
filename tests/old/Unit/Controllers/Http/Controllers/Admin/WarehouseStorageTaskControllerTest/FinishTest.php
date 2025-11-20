<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Models\WarehouseStorageTask;
use Tests\old\Unit\UnitTestCase;

class FinishTest extends UnitTestCase
{
    public function testFinishValidate()
    {
        $url = 'admin.storage-task.finish';
        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('ids 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'ids' => 'ids',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'ids' => '123,asd',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('ids 格式错误', $response->json('message'));

        $task = factory(WarehouseStorageTask::class)->create();
        $response = $this->adminSignIn()->post(route($url), [
            'ids' => $task->id,
        ]);
        $response->assertStatus(200);
    }
}
