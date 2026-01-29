<?php

namespace Http\Controllers\Home\SupportTicketsControllerTest;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

class IndexTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testIndex(): void
    {
        $user = User::query()->find(80000);
        $this->signIn($user);
        $response = $this->get(route('home.support-tickets.index'));
        $response->assertStatus(200);

        $response = $this->get(route('home.support-tickets.index', [
            'queryUserId' => 'asdasd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->signIn($user)->get(route('home.support-tickets.index', [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->signIn($user)->get(route('home.support-tickets.index', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }
}
