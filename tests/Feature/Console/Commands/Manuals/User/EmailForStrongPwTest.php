<?php

namespace Tests\Feature\Console\Commands\Manuals\User;

use App\Console\Commands\Manuals\User\ScanStrongPw;
use App\Services\Internal\Sender\SenderService;
use App\User;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\FeatureTestCase;

class EmailForStrongPwTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();

        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    public function testHandle()
    {
        Redis::sadd(ScanStrongPw::KEY_SCAN_STRONG_CLIENTS, 80000);
        $mock = Mockery::mock(SenderService::class)->makePartial();
        $mock->shouldReceive('email')->withAnyArgs()->andReturn(new Response(200, [], json_encode([
            'code' => 200,
            'message' => '调用成功'
        ])));
        $this->instance(SenderService::class, $mock);

        $this->artisan('manuals:user:email-for-strong-pw')
            ->assertSuccessful();

        var_dump("运行完成、\n");
    }
}
