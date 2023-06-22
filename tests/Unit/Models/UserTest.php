<?php

namespace Tests\Unit\Models;

use App\Mail\UserRegister;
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
}
