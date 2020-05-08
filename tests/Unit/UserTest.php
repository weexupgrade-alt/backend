<?php

namespace Tests\Unit;

use App\UserStatement;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Exceptions\UserStatementException;

class UserTest extends TestCase
{
    use DatabaseMigrations;

    public function testUserStatement() {
        $user = factory(\App\User::class)->create();
        $user = \App\User::find($user->id);

        $user->addBalance(20, 'this is a test');
        $user = \App\User::find($user->id);
        $this->assertEquals(20, $user->balance);
        $this->assertDatabaseHas('user_statements', ['in' => 20]);
        $this->assertEquals(20, $user->creditPlusAmount());

        $user->deduceBalance(10, 'this is also a test');
        $this->assertEquals(10, $user->balance);
        $this->assertDatabaseHas('user_statements', ['out' => 10]);

        //修改信用额度
        $user->credit = 2000;
        $user->save();
        $user->deduceBalance(11, 'this is also a test');
        $this->assertDatabaseHas('user_statements', ['out' => 11]);
        $this->assertEquals(-1, $user->balance);

       //用户信用额度和余额不足 报错
        $this->expectException(UserStatementException::class);
        $user->deduceBalance(200000, 'this is also a test');
    }
}
