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
        $this->withoutExceptionHandling();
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

    /**
     * 获取个人令牌删除马帮数据
     */
    public function testGetPersonalTokenWithoutMabangTokenSuccess()
    {
        $user = factory(User::class)->create([
            'confirmed_clause' => true,
            'email_verify' => 1,
            'erp_name' => User::ERP_MABANG,
        ]);
        $this->signIn($user)->get(route('home.account.personal-tokens'))
            ->assertStatus(200)->assertJsonPath('data', [
                [
                    "name" => "至美通",
                    "token" => null
                ]
            ]);
    }
    /**
     * 获取个人令牌返回其他erp数据
     */
    public function testGetPersonalTokenWithOtherErpSuccess()
    {
        $user = factory(User::class)->create([
            'confirmed_clause' => true,
            'email_verify' => 1,
            'erp_name' => $this->faker()->randomElement([
                User::ERP_DIANXIAOMI,
                User::ERP_SHOPELF,
                User::ERP_SAIHE,
                User::ERP_TONGTU,
                User::ERP_ECPP,
                User::ERP_YICANG,
                User::ERP_SDGJ,
                User::ERP_IOTEASY,
                User::ERP_NETSUITE,
                User::ERP_SELLERBOOT,
                User::ERP_JSTERP,
                User::ERP_YAYI,
                User::ERP_JH,
                User::ERP_HLT,
                User::ERP_LINGXING,
                User::ERP_S2,
                User::ERP_IKAI,
                User::ERP_JHERP,
                User::ERP_COFFEE,
                User::ERP_JUNGLE,
                User::ERP_SOGOODSELLER,
                User::ERP_SISHUN,
            ]),
        ]);
        $this->signIn($user)->get(route('home.account.personal-tokens'))
            ->assertStatus(200)->assertSee('client_id');
    }
}
