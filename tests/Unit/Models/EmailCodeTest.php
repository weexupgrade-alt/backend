<?php

namespace Tests\Unit\Models;

use App\EmailCode;
use App\Services\Sender\SenderService;
use App\User;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class EmailCodeTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function testSendEmailCode()
    {
        $mock = Mockery::mock(SenderService::class)->makePartial();
        $mock->shouldReceive('email')->withAnyArgs()->andReturn(new Response(200, [], json_encode([
            'code' => 200,
            'message' => '调用成功'
        ])));
        $this->instance(SenderService::class, $mock);

        EmailCode::sendCode("aaa@test.com", null);
        //断言没有抛出异常
        $this->expectOutputString('');
    }
}
