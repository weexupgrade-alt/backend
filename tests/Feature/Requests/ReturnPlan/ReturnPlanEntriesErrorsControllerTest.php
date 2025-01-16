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

        // state 为空
        $response = $this->getJson(
            route('return-plan.errors.index', [
                'state' => '',
            ])
        );
        $response->assertStatus(400);
    }
}
