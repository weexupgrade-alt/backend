<?php

namespace Http\Controllers\Home\InventoryLogControllerTest;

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
    public function testIndex()
    {
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->get(route('home.inventory-logs.index'));
        $response->assertOk();

        $response = $this->get(route('home.inventory-logs.index', ['queryType' => 'zxc']));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('选定的 query type 是无效的', $content['message']);

        $response = $this->get(
            route(
                'home.inventory-logs.index',
                [
                    'queryType' => 'in',
                    'exportExcel' => 'asd'
                ]
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->signIn($user)->get(route('home.inventory-logs.index', [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->signIn($user)->get(route('home.inventory-logs.index', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }
}
