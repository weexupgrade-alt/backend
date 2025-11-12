<?php

namespace Tests\old\Unit\Models;

use App\Services\Global\RequestCache;
use App\Services\Internal\Sender\SenderService;
use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\old\TestCase;

class UserTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function testSendEmailVerification()
    {
        $mock = Mockery::mock(SenderService::class)->makePartial();
        $mock->shouldReceive('email')->withAnyArgs()->andReturn(new Response(200, [], json_encode([
            'code' => 200,
            'message' => '调用成功'
        ])));
        $this->instance(SenderService::class, $mock);

        $user = factory(User::class)->make([
            'email_verify_token' => 'aaa'
        ]);
        Mail::fake();
        $user->sendEmailVerification();
        //断言没有抛出异常
        $this->expectOutputString('');
    }

    public function testGetUserinfoFromInstance()
    {
        $user = factory(User::class)->make();
        $mock = $this->getMockBuilder(UserPanelService::class)
            ->onlyMethods(['getUser'])
            ->getMock();
        $mock->expects($this->once()) // 只能调用一次
            ->method('getUser')
            ->willReturn($user->toArray());
        app()->instance('user_panel', $mock);
        $res = $user->getUserFromPanel();
        $this->assertEquals($user->toArray(), $res);
        $res2 = $user->getUserFromPanel();
        $this->assertEquals($res, $res2);
    }

    public function testIsDisabledUser()
    {
        $mock = Mockery::mock(UserPanelService::class)->makePartial();
        $mock->shouldReceive('pushUser')->withAnyArgs();
        $this->instance('user_panel', $mock);
        $user = factory(User::class)->create([
            'default_warehouse' => 1,
        ]);

        // 用户正常情况
        $mock = $this->getMockBuilder(UserPanelService::class)
            ->onlyMethods(['getUser'])
            ->getMock();
        $userData = $user->toArray();
        $userData['status'] = 'active';
        $mock->expects($this->once())
            ->method('getUser')
            ->willReturn($userData);
        app()->instance('user_panel', $mock);
        $this->assertEquals(User::isDisabledUser($user->id), false);
        // 同时，此时应当缓存到了 RequestCache 里
        $this->assertEquals(app(RequestCache::class)->getUserStatus($user->id), $userData['status']);

        // 用户禁用情况
        $userData['status'] = 'disabled';
        $mock = $this->getMockBuilder(UserPanelService::class)
            ->onlyMethods(['getUser'])
            ->getMock();
        $mock->expects($this->once()) // 只能调用一次
            ->method('getUser')
            ->willReturn($userData);
        app()->instance('user_panel', $mock);
        // 因为前面用户状态已经缓存到 $global 所以这里无需从面板获取，此时用户状态应该是 active
        $this->assertEquals(User::isDisabledUser($user->id), false);
        // 清除掉 global 里的数据，再次获取用户状态，此时应当是 disabled
        app(RequestCache::class)->setUserStatus($user->id, null);
        $this->assertEquals(User::isDisabledUser($user->id), true);
    }
}
