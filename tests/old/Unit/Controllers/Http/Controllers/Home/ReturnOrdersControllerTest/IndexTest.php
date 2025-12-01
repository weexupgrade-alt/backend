<?php

namespace Http\Controllers\Home\ReturnOrdersControllerTest;

use App\ReturnOrder;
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
    public function testIndex()
    {
        $user = User::query()->find(80000);
        $order = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
        ]);

        $response = $this->signIn($user)->get(route('home.return-orders.index'));
        $response->assertOk();

        $response = $this->signIn($user)->get(
            route('home.return-orders.index', [
                'exportExcel' => 'asd',
            ])
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        // 验证一下日期范围的验证规则
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $response = $this->signIn($user)->get(
                route('home.return-orders.index', [
                    'queryDateRange' => $key,
                ])
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
        $response = $this->signIn($user)->get(
            route('home.return-orders.index', [
                'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition(),
            ])
        );
        $response->assertOk();
    }
}
