<?php

namespace Http\Controllers\Admin\HomeControllerTest;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

class RevisionableTest extends TestCase
{
    // 方便生成fake数据
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testRevisionable()
    {
        $url = route('admin.dashboard.revisionable', [
            'queryUserId' => 'asdasd',
        ]);
        $response = $this->adminSignIn()->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route('admin.dashboard.revisionable', [
            'queryUserId' => 1,
            'queryModelId' => 'asdasd',
        ]);
        $response = $this->adminSignIn()->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 的最小长度为 80000 位', $content['message']);

        $url = route('admin.dashboard.revisionable', [
            'queryUserId' => 80000,
            'queryModelId' => 'asdasd',
        ]);
        $response = $this->adminSignIn()->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('query model id 必须是个整数', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->adminSignIn()->get(route('admin.dashboard.revisionable', [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->adminSignIn()->get(route('admin.dashboard.revisionable', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }
}
