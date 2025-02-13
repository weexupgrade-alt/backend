<?php

namespace Feature\Requests\ReturnPlan;

use App\Http\Controllers\ReturnPlan\ReturnPlanEntriesController;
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
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->signIn($userInfo);
    }

    /**
     * 校验 Index 请求
     */
    public function testIndexRequest()
    {
        $this->mockUserPanel([]);
        $response = $this->getJson(
            route('return-plan.errors.index', [
                'state' => 'finished',
            ])
        );
        $response->assertOk();

        // 不在 in 中
        $response = $this->getJson(
            route('return-plan.errors.index', [
                'state' => 'finished1',
            ])
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('选定的 状态 是无效的', $content['message']);

        // state 为空
        $response = $this->getJson(
            route('return-plan.errors.index', [
                'state' => '',
            ])
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('状态 字段必须填写', $content['message']);
    }

    /**
     * 校验 Show 请求
     */
    public function testShowRequest()
    {
        $error = factory(ReturnPlanEntryError::class)->create();
        $response = $this->getJson(
            route('return-plan.errors.show', [
                'error' => $error->id])
        );
        $response->assertOk();

        // id 不是整数
        $response = $this->getJson(
            route('return-plan.errors.show', [
                'error' => 'abc',
            ])
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 必须是个整数', $content['message']);

        // id 小于 1
        $response = $this->getJson(
            route('return-plan.errors.show', [
                'error' => 0,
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
        $error = factory(ReturnPlanEntryError::class)->create(['user_id' => $this->userId]);
        $response = $this->patchJson(
            route('return-plan.errors.update', [
                'error' => $error->id,
            ]),
            [
                'action' => 'discard',
            ]
        );
        $response->assertOk();

        // action 为空
        $response = $this->patchJson(
            route('return-plan.errors.update', [
                'error' => $error->id,
            ]),
            [
                'action' => '',
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('action 字段必须填写', $content['message']);

        // action 不在 in 中
        $response = $this->patchJson(
            route('return-plan.errors.update', [
                'error' => $error->id,
            ]),
            [
                'action' => 'discard1',
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('选定的 action 是无效的', $content['message']);

        // action 为 change-barcode 时，new_barcode 为空
        $response = $this->patchJson(
            route('return-plan.errors.update', [
                'error' => $error->id,
            ]),
            [
                'action' => 'change-barcode',
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals(' 产品不存在，请确认', $content['message']);

        // action 为 change-barcode 时，new_barcode 不是字符串
        $response = $this->patchJson(
            route('return-plan.errors.update', [
                'error' => $error->id,
            ]),
            [
                'action' => 'change-barcode',
                'new_barcode' => 123,
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('new barcode 必须是字符串', $content['message']);

        // id 不是整数
        $response = $this->patchJson(
            route('return-plan.errors.update', [
                'error' => 'abc',
            ]),
            [
                'action' => 'discard',
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 必须是个整数', $content['message']);

        // id 小于 1
        $response = $this->patchJson(
            route('return-plan.errors.update', [
                'error' => 0,
            ]),
            [
                'action' => 'discard',
            ]
        );
        $response->assertStatus(400);
        $content = $response->json();
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }
}
