<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Home\WarehouseStorageTaskControllerTest;

use App\User;
use Tests\old\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    public function testIndexValidate()
    {
        $url = 'home.storage-task.list';
        $user = User::query()->first();

        $response = $this->signIn($user)->get(route($url));
        $response->assertOk();

        $response = $this->signIn($user)->get(route($url, [
            'queryDateRange' => 'asdasd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('日期范围格式错误', $response->json('message'));
    }
}
