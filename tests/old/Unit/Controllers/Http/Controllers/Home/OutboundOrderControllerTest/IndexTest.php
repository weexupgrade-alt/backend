<?php

namespace Http\Controllers\Home\OutboundOrderControllerTest;

use App\OutboundOrder;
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
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $resposne = $this->signIn($user)->get(route('home.outbound-orders.index'));
        $resposne->assertStatus(200);

        $resposne = $this->signIn($user)->get(route('home.outbound-orders.index', [
            'exportExcel' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $resposne = $this->signIn($user)->get(route('home.outbound-orders.index', [
            'queryIsMultiOrder' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('选定的 query is multi order 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $resposne = $this->signIn($user)->get(route('home.outbound-orders.index', [
            'isOutOfStock' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('is out of stock 必须是数字', $content['message']); // @codingStandardsIgnoreLine


        $resposne = $this->signIn($user)->get(route('home.outbound-orders.index', [
            'isTransport' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('is transport 必须是数字', $content['message']); // @codingStandardsIgnoreLine


        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->signIn($user)->get(route('home.outbound-orders.index', [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->signIn($user)->get(route('home.outbound-orders.index', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }
}
