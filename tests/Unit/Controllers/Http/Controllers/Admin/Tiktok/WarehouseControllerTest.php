<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\Tiktok;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Models\Tiktok\TkRequestErrorLog;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Tests\Traits\SignIn;

class WarehouseControllerTest extends TestCase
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
     * 测试货主绑定仓库
     */
    public function testTiktokUserBindWarehouseSuccess()
    {
        $warehouse = Warehouse::first();
        $this->assertEmpty($this->shopInfo->tk_warehouse_map);
        $this->signIn($this->user)->postJson(route('tiktok.bind-warehouse'), [
            'shop_id' => (string)$this->shopInfo->shop_id,
            'warehouse_map' => [$this->faker->randomNumber(9) => $warehouse->code],
        ])->assertOk();
        $this->assertNotEmpty($this->shopInfo->refresh()->tk_warehouse_map);
    }
    /**
     * @group Tiktok
     * 测试获取仓库绑定列表
     */
    public function testTiktokWarehouseMapListSuccess()
    {
        $warehouse = Warehouse::first();
        $this->shopInfo->tk_warehouse_map = [$this->faker->randomNumber(9) => $warehouse->code];
        $this->shopInfo->save();
        $this->signIn($this->user)->get(route('tiktok.warehouse-map', ['shop_id' => $this->shopInfo->shop_id]))
            ->assertOk()
            ->assertJsonFragment($this->shopInfo->tk_warehouse_map);
    }
    /**
     * @group Tiktok
     * 测试获取仓库列表
     */
    public function testTiktokWarehouseListSuccess()
    {
        Http::fakeSequence()
            ->push(json_encode([
                "code" => 0,
                "data" => [
                    "warehouses" => [
                        [
                            "fbt_warehouse_id" => "121219993203023",
                            "warehouse_ids" => [
                                "161213293423029",
                                "181213293423030",
                            ],
                            "name" => "TikTok_Eastvale(CA)",
                            "type" => "SALES_WAREHOUSE",
                            "subscribed" => true,
                            "addresses" => [
                                [
                                    "postal_code" => "92376",
                                    "region_code" => "US",
                                    "state" => "CA",
                                    "district" => "San Bernardino",
                                    "city" => "Rialto",
                                    "address_line_1" => "1420 Tamarind Ave, Rialto, San Bernardino",
                                    "address_line_2" => " ",
                                    "address_line_3" => " ",
                                ],
                            ],
                            "logistics_services" => [
                                [
                                    "id" => "12123232323",
                                    "name" => "Fulfilled by TikTok Shop-Standard",
                                    "subscribed" => true,
                                ],
                            ],
                        ],
                    ],
                ],
                "message" => "Success",
                "request_id" => "202203070749000101890810281E8C70B7",
            ]))
            ->whenEmpty(Http::response());
        $this->signIn($this->user)->get(route('tiktok.tk-warehouse-list', [
                'shop_id' => $this->shopInfo->shop_id
            ]))
            ->assertOk()
            ->assertJsonFragment(["fbt_warehouse_id" => "121219993203023"]);
    }

    /**
     * @group Tiktok
     * 测试获取仓库列表 - 失败
     */
    public function testTiktokWarehouseListConnectFail()
    {
        Http::fake(['*' => function ($request) {
            throw new ConnectionException('connection error');
        }]);
        $this->signIn($this->user)->get(route('tiktok.tk-warehouse-list', [
            'shop_id' => $this->shopInfo->shop_id
        ]))->assertOk();
        $this->assertStringContainsString('connection error', json_encode(TkRequestErrorLog::first()->response));
    }

    /**
     * @group Tiktok
     * 测试获取仓库列表 - 失败
     */
    public function testTiktokWarehouseListRequestFail()
    {
        Http::fake(['*' => function ($request) {
            throw new RequestException(new Response(new Psr7Response(403)));
        }]);
        $this->signIn($this->user)->get(route('tiktok.tk-warehouse-list', [
            'shop_id' => $this->shopInfo->shop_id
        ]))->assertOk();
        $this->assertStringContainsString('403', json_encode(TkRequestErrorLog::first()->response));
    }

    /**
     * @group Tiktok
     * 测试获取仓库列表 - 失败
     */
    public function testTiktokWarehouseListFail()
    {
        Http::fake(['*' => function ($request) {
            throw new Exception('fatal error');
        }]);
        $this->signIn($this->user)->get(route('tiktok.tk-warehouse-list', [
            'shop_id' => $this->shopInfo->shop_id
        ]))->assertOk();
        $this->assertStringContainsString('fatal error', json_encode(TkRequestErrorLog::first()->response));
    }
}
