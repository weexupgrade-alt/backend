<?php

namespace Feature\Admin;

use App\Http\Controllers\ReturnPlan\ReturnPlanEntriesController;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\Rules\SnowflakeId;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ReturnPlanEntriesErrorsControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::query()->first();
    }

    /**
     * 校验 Show 请求
     */
    public function testShowRequest()
    {
        $error = factory(ReturnPlanEntryError::class)->create();
        $response = $this->adminSignIn()->getJson(
            route('admin.return-plan-entry-errors.show', [
                'return_plan_entry_error' => $error->id])
        );
        $response->assertOk();

        // id 不是整数
        $response = $this->getJson(
            route('admin.return-plan-entry-errors.show', [
                'return_plan_entry_error' => 'abc',
            ])
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 必须是个整数', $content['message']);

        // id 小于 1
        $response = $this->getJson(
            route('admin.return-plan-entry-errors.show', [
                'return_plan_entry_error' => 0,
            ])
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

    /**
     * 校验 Update 请求
     */
    public function testUpdateRequest()
    {
        $error = factory(ReturnPlanEntryError::class)->create(['user_id' => $this->user->id]);
        $response = $this->adminSignIn()->putJson(
            route('admin.return-plan-entry-errors.update', [
                'return_plan_entry_error' => $error->id,
            ]),
            [
                'photos' => ['photo1', 'photo2'],
            ]
        );
        $response->assertOk();

        // id 不是整数
        $response = $this->putJson(
            route('admin.return-plan-entry-errors.update', [
                'return_plan_entry_error' => 'abc',
            ]),
            [
                'photos' => ['photo1', 'photo2'],
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 必须是个整数', $content['message']);

        // id 小于 1
        $response = $this->putJson(
            route('admin.return-plan-entry-errors.update', [
                'return_plan_entry_error' => 0,
            ]),
            [
                'photos' => ['photo1', 'photo2'],
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        // photos 为空
        $response = $this->putJson(
            route('admin.return-plan-entry-errors.update', [
                'return_plan_entry_error' => $error->id,
            ]),
            [
                'photos' => [],
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('photos 字段必须填写', $content['message']);

        // photos 不是数组
        $response = $this->putJson(
            route('admin.return-plan-entry-errors.update', [
                'return_plan_entry_error' => $error->id,
            ]),
            [
                'photos' => 'photo1',
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('photos 必须是个数组', $content['message']);

        // photos 中有非字符串
        $response = $this->putJson(
            route('admin.return-plan-entry-errors.update', [
                'return_plan_entry_error' => $error->id,
            ]),
            [
                'photos' => ['photo1', 1],
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('photos.1 必须是字符串', $content['message']);
    }
}
