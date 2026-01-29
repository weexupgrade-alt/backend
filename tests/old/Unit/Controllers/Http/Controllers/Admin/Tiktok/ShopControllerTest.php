<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\Tiktok;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\User;
use Database\Seeders\TestingSeeder;
use Exception;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class ShopControllerTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;
    use SignIn;

    private $user;

    public function setUp(): void
    {
        parent::setUp();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $this->seed(TestingSeeder::class);
        $this->user = User::first();
    }

    /**
     * @group Tiktok
     * 测试店铺列表
     */
    public function testTiktokShopListSuccess()
    {
        $shop = factory(ThirdPartyShopInfo::class)->create(['user_id' => $this->user->id]);
        $this->signIn($this->user)->get(route('tiktok.shop-list'))
            ->assertOk()
            ->assertJsonFragment(['shop_id' => (string)$shop->shop_id]);
    }

    /**
     * @group Tiktok
     * 测试货主绑定店铺
     */
    public function testTiktokUserBindShopSuccess()
    {
        Http::fakeSequence()
            ->push(json_encode([
                "code" => 0,
                "message" => "success",
                "data" => [
                    "access_token" => "ROW_sbuBmwAAAADhwZ9yp_QxdYVAzGXJZ8Gt0NQBCVFvP1BQYb06k7_-THadT41NgtQH4RW7XQ7KYnTwxzKY7eQ5OR12Q0nbkGGb_IHwBn-nZJ_FXXdoyAFmn_z8yw4e04h2FNqGuSlt7GrRSXudPCa-XDwcvFyw7rK3",
                    "access_token_expire_in" => 1740199515,
                    "refresh_token" => "ROW_i3GM8QAAAABs0yASKcXpoyp7mIXDpjMwpuu4J794Ly0JA76_TLG4KdOUkVjrM3qUeW6l8nUxDz8",
                    "refresh_token_expire_in" => 1746798282,
                    "open_id" => "XZZ-9wAAAAB2YcvLnIWvZ_9F9HQA_-_N3CFjfqjOiLuRgFhRlL69dw",
                    "seller_name" => "SANDBOX7469007154514495240",
                    "seller_base_region" => "CN",
                    "user_type" => 0,
                    "granted_scopes" => [
                        "seller.shop.info",
                        "seller.return_refund.basic",
                        "seller.authorization.info",
                        "seller.order.info",
                        "seller.finance.info",
                        "seller.fulfillment.basic",
                        "seller.global_product.category.info",
                        "seller.global_product.delete",
                        "seller.global_product.info",
                        "seller.global_product.write",
                        "seller.logistics",
                        "seller.fulfillment.package.write",
                    ],
                ],
                "request_id" => "20250215044514AF5AFB60B419851E2B92",
            ]))
            ->push(json_encode([
                "code" => 0,
                "data" => [
                    "shops" => [
                        [
                            "id" => "7000714532876273420",
                            "name" => "Maomao beauty shop",
                            "region" => "US",
                            "seller_type" => "CROSS_BORDER",
                            "cipher" => "GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3",
                            "code" => "CNGBCBA4LLU8",
                        ],
                    ],
                ],
                "message" => "Success",
                "request_id" => "202203070749000101890810281E8C70B7",
            ]))
            ->whenEmpty(Http::response());
        $this->signIn($this->user)->postJson(route('tiktok.auth-shop'), ['code' => $this->faker->word()])->assertOk();
        $this->assertEquals(1, ThirdPartyShopInfo::count());
        $this->assertEquals(1, TkPullOrderUserConfig::count());
    }

    /**
     * @group Tiktok
     * 测试货主绑定店铺 - 失败
     */
    public function testTiktokUserBindShopConnectFail()
    {
        Http::fake(['*' => function ($request) {
            throw new ConnectionException('connection error');
        }]);
        $this->signIn($this->user)->postJson(route('tiktok.auth-shop'), ['code' => $this->faker->word()])->assertSee('connection error');

        $this->assertEquals(0, ThirdPartyShopInfo::count());
        $this->assertEquals(0, TkPullOrderUserConfig::count());
    }

    /**
     * @group Tiktok
     * 测试货主绑定店铺 - 失败
     */
    public function testTiktokUserBindShopRequestFail()
    {
        Http::fake(['*' => function ($request) {
            throw new RequestException(new Response(new Psr7Response(403)));
        }]);
        $this->signIn($this->user)->postJson(route('tiktok.auth-shop'), ['code' => $this->faker->word()])->assertSee('403');

        $this->assertEquals(0, ThirdPartyShopInfo::count());
        $this->assertEquals(0, TkPullOrderUserConfig::count());
    }

    /**
     * @group Tiktok
     * 测试货主绑定店铺 - 失败
     */
    public function testTiktokUserBindShopFail()
    {
        Http::fake(['*' => function ($request) {
            throw new Exception('fatal error');
        }]);
        $this->signIn($this->user)->postJson(route('tiktok.auth-shop'), ['code' => $this->faker->word()])->assertSee('fatal error');

        $this->assertEquals(0, ThirdPartyShopInfo::count());
        $this->assertEquals(0, TkPullOrderUserConfig::count());
    }
}
