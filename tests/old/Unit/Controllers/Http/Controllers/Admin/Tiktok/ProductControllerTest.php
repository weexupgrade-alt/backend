<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\Tiktok;

use App\Commodity;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class ProductControllerTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;
    use SignIn;

    private $user;
    private $userConfig;
    private $shopInfo;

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

        $this->userConfig = factory(TkPullOrderUserConfig::class)->create();
        $this->shopInfo = $this->userConfig->thirdPartyShopInfo;
        $this->user = User::find($this->userConfig->user_id);
    }

    /**
     * @group Tiktok
     * 测试货主绑定商货
     */
    public function testTiktokUserBindProductSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);
        $this->signIn($this->user)->postJson(route('tiktok.bind-product-sku'), [
            'shop_id' => (string)$this->shopInfo->shop_id,
            'third_party_product_id' => (string)$this->faker->randomNumber(9),
            'third_party_sku_id' => (string)$this->faker->randomNumber(9),
            'third_party_seller_sku' => (string)$this->faker->numerify('SKU#######'),
            'local_sku_id' => (string)$commodity->id,
            'local_seller_sku' => (string)$commodity->SKU,
        ])->assertOk();
        $this->assertEquals(1, ThirdPartyShopCommodityMap::count());
    }
    /**
     * @group Tiktok
     * 测试商货列表
     */
    public function testTiktokBindListSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);
        factory(ThirdPartyShopCommodityMap::class)->create([
            'user_id' => $this->user->id,
            'third_party_shop_info_id' => $this->shopInfo->id,
            'local_sku_id' => $commodity->id,
            'local_seller_sku' => $commodity->SKU,
        ]);

        $this->signIn($this->user)->get(route('tiktok.bind-list', ['shop_id' => $this->shopInfo->shop_id]))
            ->assertOk()
            ->assertJsonFragment(['local_sku_id' => (int)$commodity->id]);
    }
    /**
     * @group Tiktok
     * 测试商品列表
     */
    public function testTiktokProductListSuccess()
    {
        Http::fakeSequence()
            ->push(json_encode([
                "code" => 0,
                "data" => [
                    "total_count" => 200,
                    "products" => [
                        [
                            "id" => "1729592969712207008",
                            "title" => "Short Boat Invisible Socks",
                            "status" => "ACTIVATE",
                            "skus" => [
                                [
                                    "id" => "1729592969712207012",
                                    "seller_sku" => "Color-Red-XM01",
                                    "price" => [
                                        "currency" => "USD",
                                        "tax_exclusive_price" => "111.01",
                                        "sale_price" => "121.11",
                                    ],
                                    "inventory" => [
                                        [
                                            "warehouse_id" => "7068517275539719942",
                                            "quantity" => 999,
                                        ],
                                    ],
                                    "list_price" => [
                                        "amount" => "1",
                                        "currency" => "USD",
                                    ],
                                    "external_list_prices" => [
                                        [
                                            "source" => "SHOPIFY_COMPARE_AT_PRICE",
                                            "amount" => "1",
                                            "currency" => "USD",
                                        ],
                                    ],
                                ],
                            ],
                            "sales_regions" => [
                                "US",
                            ],
                            "create_time" => 1234567890,
                            "update_time" => 1234567800,
                            "product_sync_fail_reasons" => [
                                "The required qualification is missed.",
                            ],
                            "is_not_for_sale" => true,
                            "recommended_categories" => [
                                [
                                    "id" => "853000",
                                    "local_name" => "Botol & Stoples Penyimpanan",
                                ],
                            ],
                            "listing_quality_tier" => "POOR",
                            "integrated_platform_statuses" => [
                                [
                                    "platform" => "TOKOPEDIA",
                                    "status" => "PLATFORM_DEACTIVATED",
                                ],
                            ],
                            "audit" => [
                                "status" => "AUDITING",
                            ],
                        ],
                    ],
                    "next_page_token" => "b2Zmc2V0PTAK",
                ],
                "message" => "Success",
                "request_id" => "202203070749000101890810281E8C70B7",
            ]))
            ->whenEmpty(Http::response());
        $this->signIn($this->user)->get(route('tiktok.product-list', [
                'shop_id' => $this->shopInfo->shop_id
            ]))
            ->assertOk()
            ->assertJsonFragment(["id" => "1729592969712207008"]);
    }
}
