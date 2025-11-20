<?php

namespace Tests\old\Unit\Models;

use App\EmailCode;
use App\Services\Internal\Sender\SenderService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\old\TestCase;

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

    public function testSafeDelete()
    {
        $this->artisan('migrate');

        $model = factory(EmailCode::class)->create();
        $id = $model->id;

        $model->delete();

        $model = EmailCode::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = EmailCode::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
