<?php

namespace Tests\Feature\Home;

use App\OrderAddress;
use App\ReturnOrder;
use App\User;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class HomeControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' =>  true, 'email_verify_token' => 'aaa']);
        $this->mockUserPanel($user->getAttributes());
        $user->save();
        $this->user = $user;
    }

    /**
     * 验证邮箱，成功
     */
    public function testVerifyEmailSuccess()
    {
        $this->get(route('home.verify-email', ['token' => $this->user->email_verify_token]))
            ->assertJsonPath('code', 302)
            ->assertJsonPath('data', [
                'message' => '邮箱验证成功',
                'redirect' => 'user.dashboard'
            ]);
    }

    public function testVerfiyEmailFail()
    {
        $this->get(route('home.verify-email', ['token' => 'bbb']))
            ->assertJsonPath('code', 200)
            ->assertJsonPath('data', [
                'message' => '邮箱验证失败'
            ]);
    }
}
