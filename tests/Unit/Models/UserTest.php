<?php

namespace Tests\Unit\Models;

use App\Mail\UserRegister;
use App\Services\UserPanel\UserPanelService;
use App\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class UserTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function testSendEmailVerification()
    {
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
}
