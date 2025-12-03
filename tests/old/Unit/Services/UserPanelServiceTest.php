<?php

namespace Tests\old\Unit\Services;

use App\Commodity;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\OutboundOrder;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\ReturnOrder;
use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Tests\old\TestCase;
use Tests\old\Traits\MockData;

// @codingStandardsIgnoreStart
class UserPanelServiceTest extends TestCase
{
    use WithFaker;
    use RefreshDatabase;
    use MockData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    public function mockUserServiceWithResponse($response = null)
    {
        if (is_null($response)) {
            $response = [new Response()];
        }
        $mock = new MockHandler($response);
        $handlerStack = HandlerStack::create($mock);

        $userService = $this->getMockBuilder(UserPanelService::class)
            ->setMethods(['beforeRequestParamsHandle'])
            ->getMock();
        $userService->method('beforeRequestParamsHandle')
            ->willReturn('');

//        $userService = new UserPanelService();
        $this->setPrivateValue($userService, 'client', new Client(['handler' => $handlerStack]));
        return $userService;
    }
    /**
     * 用户面板服务抛 LogicException
     * @group Unit/Services
     */
    public function testRequestFailAndThrowLogicException()
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'error message'])),
        ]);
        $this->expectException(LogicException::class);
        $userService->request("name", "get", "test", [], 'data', 'throw');
    }
    /**
     * 用户面板服务返回文件
     * @group Unit/Services
     */
    public function testRequestFileSuccess()
    {
        $body = 'some file binary data';
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], $body),
        ]);
        $result = $userService->request("name", "get", "test", [], 'file');
        $this->assertEquals($body, $result);
    }
    /**
     * 用户面板服务返回null
     * @group Unit/Services
     */
    public function testRequestNullReturnSuccess()
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(400),
        ]);
        $result = $userService->request("name", "get", "test", []);
        $this->assertEmpty($result);
    }
    /**
     * 用户面板服务无法访问
     * @group Unit/Services
     */
    public function testUserPanelServiceUnreachable()
    {
        $userService = $this->getMockBuilder(UserPanelService::class)
            ->setMethods(['beforeRequestParamsHandle'])
            ->getMock();
        $userService->expects($this->once())
            ->method('beforeRequestParamsHandle')
            ->willReturn('');
//        $userService = new UserPanelService();
        $this->expectException(ConnectException::class);
        $userService->request("name", "get", "test", []);
    }

    /**
     *
     * 用户面板获取用户信息成功
     * @group Unit/Services
     */
    public function testUserPanelGetUserInfoSuccess()
    {
        $userInfo = [
            "bill_term_type" => "none",
            "current_period_start" => "2023-03-21T00:00:00.000Z",
            "current_period_end" => "2023-03-21T00:00:00Z",
            "scope" => [
                    "profile"
                ],
            "id" => 80000,
            "username" => "test_user",
            "email" => "test_user@gmail.com",
            "password" => null,
            "late_fee_rate" => "0.10",
            "latest_billed_at" => "2023-03-21T00:00:00.000Z",
            "latest_period_start" => "2023-03-20T00:00:00.000Z",
            "latest_period_end" => "2023-03-21T00:00:00.000Z",
            "bill_term" => 0,
            "dead_term" => 0,
            "credit" => "0.00",
            "balance" => "4572.60",
            "billed_balance" => "0.00",
            "status" => "active",
            "currency" => "dollar",
            "meta" => null,
            "createdAt" => "2023-03-10T07:49:32.257Z",
            "updatedAt" => "2023-03-21T00:41:37.190Z",
            "deletedAt" => null
        ];
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => $userInfo])),
        ]);
        $result = $userService->getUser(80000);
        $this->assertEquals($userInfo, $result);
    }
    /**
     * 用户面板获取用户商品数
     * @group Unit/Services
     */
    public function testUserPanelHasMaxActiveProductsSuccess()
    {
        $product = [
            "active_max" => $this->faker->numberBetween(100, 200),
            "has_battery" => $this->faker->boolean(),
            "tranform_to_bulk_commodity" => $this->faker->boolean(),
        ];
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => $product])),
        ]);
        $result = $userService->hasMaxActiveProducts(80000, 1, Commodity::class);
        $this->assertEquals($product, $result);
    }
    /**
     * 用户面板获取用户大宗商品数
     * @group Unit/Services
     */
    public function testUserPanelGetStatedProductsSuccess()
    {
        $product = [
            "active_max" => $this->faker->numberBetween(100, 200),
            "has_battery" => $this->faker->boolean(),
            "tranform_to_bulk_commodity" => $this->faker->boolean(),
        ];
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => $product])),
        ]);
        $result = $userService->getStatedProducts('active', 80000, 1, Commodity::class);
        $this->assertEquals($product, $result);
    }
    /**
     * 用户面板获取用户大宗商品
     * @group Unit/Services
     */
    public function testUserPanelGetOneProduct()
    {
        $product = [
            "active_max" => $this->faker->numberBetween(100, 200),
            "has_battery" => $this->faker->boolean(),
            "tranform_to_commodity" => $this->faker->boolean(),
            "tranform_to_bulk_commodity" => $this->faker->boolean(),
            "null_return" => null,
        ];
        $response = new Response(
            200,
            [],
            json_encode([
                "code" => 200,
                "message" => "OK",
                "data" => [
                    [
                        "id" => 3,
                        "name" => "commodity",
                        "warehouse_id" => "1",
                        "mode" => "commodity",
                        "config" => $product,
                        "createdAt" => "2021-09-24T15:40:21.187Z",
                        "updatedAt" => "2021-09-24T15:40:21.187Z",
                        "deletedAt" => null,
                        "user_id" => 81111
                    ]
                ]
            ])
        );
        $userService = $this->mockUserServiceWithResponse([
            $response,
            $response,
            $response,
            $response,
            $response,
        ]);
        foreach ($product as $key => $value) {
            $result = $userService->getOneProduct(80000, 1, 'commodity', $key);
            $this->assertEquals($value, $result);
        }
    }
    /**
     * 用户面板获取用户列表成功
     * @group Unit/Services
     */
    public function testUserPanelGetUsersSuccess()
    {
        $userInfo = [
            "bill_term_type" => "none",
            "current_period_start" => "2023-03-21T00:00:00.000Z",
            "current_period_end" => "2023-03-21T00:00:00Z",
            "scope" => [
                    "profile"
                ],
            "id" => 80000,
            "username" => "test_user",
            "email" => "test_user@gmail.com",
            "password" => null,
            "late_fee_rate" => "0.10",
            "latest_billed_at" => "2023-03-21T00:00:00.000Z",
            "latest_period_start" => "2023-03-20T00:00:00.000Z",
            "latest_period_end" => "2023-03-21T00:00:00.000Z",
            "bill_term" => 0,
            "dead_term" => 0,
            "credit" => "0.00",
            "balance" => "4572.60",
            "billed_balance" => "0.00",
            "status" => "active",
            "currency" => "dollar",
            "meta" => null,
            "createdAt" => "2023-03-10T07:49:32.257Z",
            "updatedAt" => "2023-03-21T00:41:37.190Z",
            "deletedAt" => null
        ];
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => $userInfo])),
        ]);
        // 使用getUsers函数 要么走的是 api请求，带的有登陆用户信息
        // 要么是脚本类型手动选择货币参数，此类型不填写视为非法，所以此处加上
        $result = $userService->getUsers(80000, 'active', Warehouse::CURRENCY_USD);
        $this->assertEquals($userInfo, $result);
    }
    /**
     * 用户面板获取用户 VendorConfig
     * @group Unit/Services
     */
    public function testUserPanelGetVendorConfigSuccess()
    {
        $config = [[
            "z1" => "5.35",
            "z2" => "5.35",
            "z3" => "5.35",
            "z4" => "5.35",
            "z5" => "5.35",
            "z6" => "5.35",
            "z7" => "5.35",
            "z8" => "5.35",
            "weight" => "(0-450)"
        ],[
            "z1" => "5.51",
            "z2" => "5.51",
            "z3" => "5.69",
            "z4" => "5.81",
            "z5" => "5.93",
            "z6" => "6.24",
            "z7" => "6.34",
            "z8" => "6.67",
            "weight" => "450-900)"
        ]];

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                'data' => [[
                    "id" => 2,
                    "name" => "USPS_PM",
                    "warehouse_id" => "1",
                    "mode" => "shipping",
                    'config' => [
                        "zone_table" => $config
                    ]
                ]]
            ])),
        ]);
        $result = $userService->getVendorConfig(80000, 1, 'USPS_PM', 'shipping', 'zone_table');
        $this->assertEquals($config, $result);
    }
    /**
     * 用户面板获取用户 Discount
     * @group Unit/Services
     */
    public function testUserPanelGetOneDiscountDefaultSuccess()
    {
        $config = $this->faker->randomFloat(1, 0.1, 1);
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                'data' => [[
                    "id" => 1,
                    "name" => "handle",
                    "warehouse_id" => "1",
                    "product_type" => "commodity",
                    "mode" => "default",
                    "config" => ["value" => $config ],
                    "config_draft" => null,
                    "verify_status" => "confirm",
                    "remark" => "CREATED USER INIT COMMODITY HANDLE DISCOUNTS",
                    "createdAt" => "2023-03-10T07:49:32.629Z",
                    "updatedAt" => "2023-03-10T07:49:32.774Z",
                    "deletedAt" => null,
                    "user_id" => 80000,
                    "discount_test_id" => null,
                    "DiscountTestId" => null
                ]]
            ])),
        ]);
        $result = $userService->getOneDiscount(
            80000,
            1,
            UserPanelService::DISCOUNT_TYPE_OUTBOUND_ORDER,
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
        $this->assertEquals($config, $result);
    }
    /**
     * 用户面板获取用户 Discount
     * @group Unit/Services
     */
    public function testUserPanelGetOneDiscountByVendorSuccess()
    {
        $config = $this->faker->randomFloat(1, 0.1, 1);

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                'data' => [[
                    "id" => 42,
                    "name" => "shipping",
                    "warehouse_id" => "1",
                    "product_type" => "bulk_commodity",
                    "mode" => "by_vendor",
                    "config" => [
                        "USPS_PM" => $config,
                    ],
                    "config_draft" => null,
                    "verify_status" => "confirm",
                    "remark" => null,
                    "createdAt" => "2021-09-30T03:11:01.115Z",
                    "updatedAt" => "2021-09-30T03:11:08.179Z",
                    "deletedAt" => null,
                    "user_id" => 80000,
                    "discount_test_id" => null,
                    "DiscountTestId" => null
                ]]
            ])),
        ]);
        $result = $userService->getOneDiscount(
            80000,
            1,
            UserPanelService::DISCOUNT_TYPE_OUTBOUND_ORDER,
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_VENDOR,
            'USPS_PM'
        );
        $this->assertEquals($config, $result);
    }
    /**
     * 用户面板获取用户 Discount
     * @group Unit/Services
     */
    public function testUserPanelGetOneDiscountByMonthSuccess()
    {
        $month = "month_" . Carbon::now("UTC")->month;
        $discount = $this->faker->randomFloat(1, 0.1, 1);
        $config[$month] = $discount;

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                'data' => [[
                    "id" => 42,
                    "name" => "storage",
                    "warehouse_id" => "1",
                    "product_type" => "bulk_commodity",
                    "mode" => "by_vendor",
                    "config" => $config,
                    "config_draft" => null,
                    "verify_status" => "confirm",
                    "remark" => null,
                    "createdAt" => "2021-09-30T03:11:01.115Z",
                    "updatedAt" => "2021-09-30T03:11:08.179Z",
                    "deletedAt" => null,
                    "user_id" => 80000,
                    "discount_test_id" => null,
                    "DiscountTestId" => null
                ]]
            ])),
        ]);
        $result = $userService->getOneDiscount(
            80000,
            1,
            UserPanelService::DISCOUNT_TYPE_OUTBOUND_ORDER,
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_MONTH
        );
        $this->assertEquals($discount, $result);
    }
    /**
     * 用户面板获取用户 Discount
     * @group Unit/Services
     */
    public function testUserPanelGetOneDiscountNullSuccess()
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => [[]]])),
        ]);
        $result = $userService->getOneDiscount(
            80000,
            1,
            UserPanelService::DISCOUNT_TYPE_OUTBOUND_ORDER,
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
        $this->assertEmpty($result);
    }
    /**
     * 用户面板创建用户
     * @group Unit/Services
     */
    public function testUserPanelPushUserSuccess()
    {
        $warehouse = factory(Warehouse::class)->create();
        $warehouse->code = 'IL1';
        $warehouse->save();
        $user = (object)[
            'id' => $this->faker->numberBetween(80000, 100000),
            'username' => $this->faker->word(),
            'email' => $this->faker->email(),
            'state' => 'active'
        ];

        $warehouseCount = Warehouse::query()->where("code", "IL1")->count();
        $responseArr = [];
        for ($i = 0; $i < $warehouseCount + 2; $i++) {
            $responseArr[] = new Response(200, [], json_encode(['code' => 200, 'message' => 'OK']));
        }

        $userService = $this->mockUserServiceWithResponse($responseArr);
        $userService->pushUser($user);
        $this->assertTrue(true);
    }
    /**
     * 用户面板创建用户失败抛异常
     * @group Unit/Services
     */
    public function testUserPanelPushUserFailWithException()
    {
        $user = (object)[
            'id' => $this->faker->numberBetween(80000, 100000),
            'username' => $this->faker->word(),
            'email' => $this->faker->word(),
            'state' => 'active'
        ];
        $userService = $this->mockUserServiceWithResponse([
            new Response(422, [], json_encode([
                "code" => 422,
                "message" => "VALIDATION_ERROR",
                "data" => [
                    [
                        "type" => "email",
                        "message" => "The 'email' field must be a valid e-mail.",
                        "field" => "email",
                        "actual" => $user->email,
                        "nodeID" => "USER.PANEL",
                        "action" => "users.create"
                    ]
                ]
            ]))
        ]);
        $this->expectExceptionMessage("The 'email' field must be a valid e-mail.");
        $userService->pushUser($user);
    }
    /**
     * 用户面板创建产品日志
     * @group Unit/Services
     */
    public function testUserPanelWriteProductLogSuccess()
    {
        $user = (object)[
            'id' => $this->faker->numberBetween(80000, 100000),
            'username' => $this->faker->word(),
            'email' => $this->faker->email(),
            'state' => 'active'
        ];
        $userService = $this->mockUserServiceWithResponse();
        $result = $userService->writeProductLog($user, 1, 1, 'commodity', 'active');
        $this->assertEmpty($result);
    }
    /**
     * 用户面板修改用户状态
     * @group Unit/Services
     */
    public function testUserPanelChangeUserStatusSuccess()
    {
        $userId = 80000;
        $user = User::find($userId);
        // 测试启用的情况
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                "code" => 200,
                "message" => "OK",
                "data" => ['status' => 'active']
            ]))
        ]);
        $userService->changeUserStatus($userId, 'active');
        // 主服务的用户表状态应当也一同修改了
        $this->assertEquals($user->refresh()->state, 'active');

        // 再测试下禁用的情况
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                "code" => 200,
                "message" => "OK",
                "data" => ['status' => 'disabled']
            ]))
        ]);
        $userService->changeUserStatus($userId, 'disabled');
        // 主服务的用户表状态应当也一同修改了
        $this->assertEquals($user->refresh()->state, 'disabled');
    }
    /**
     * 用户面板修改用户邮箱
     * @group Unit/Services
     */
    public function testUserPanelUpdateUserInfoSuccess()
    {
        $userService = $this->mockUserServiceWithResponse();
        $result = $userService->updateUserInfo(80000, $this->faker->email());
        $this->assertEmpty($result);
    }
    /**
     * 用户面板用户支付 - 构造 details
     * @group Unit/Services
     */
    public function testUserPanelPaySuccess()
    {
        $charges = array_column($this->getChargeNamesMockData(), 'chinese_name');
        $details = [];
        $amount = 0;
        foreach ($charges as $item) {
            $planAmount = $this->faker->randomFloat(2, 1, 100);
            $amount = round($amount + $planAmount, 2);
            $details[] = (object)[
                'name' => $item,
                'plan_amount' => $planAmount,
                'chargeable_type' => Commodity::class,
                'chargeable_id' => $this->faker->numerify('#################')
            ];
        }
        $details[] = (object)[
            'name' => $this->faker->randomElement($charges),
            'plan_amount' => 0,
            'chargeable_type' => Commodity::class,
            'chargeable_id' => $this->faker->numerify('#################')
        ];
        $user = [
            'id' => $this->faker->numberBetween(80000, 99999),
            'username' => $this->faker->word(),
            'email' => $this->faker->email(),
            'state' => 'active'
        ];

        // 设置费用名目缓存
        Cache::put('charge_names', $this->getChargeNamesMockData());

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                "code" => 200,
                "message" => "OK",
                "data" => $user
            ]))
        ]);
        $result = $userService->pay(
            (object)$user,
            1,
            UserPanelService::CHARGE_MODE_ONCE,
            $details,
            $amount,
            Warehouse::CURRENCY_USD,
        );
        $this->assertEquals($result, $user);
    }
    /**
     * 用户面板用户toInvoice
     * @group Unit/Services
     */
    public function testUserPanelToInvoiceSuccess()
    {
        $amount = $this->faker->randomFloat(2, 1, 100);
        $details = [[
            'name' => "STORAGE",
            'plan_amount' => $amount,
            'charged_at' => Carbon::now("UTC"),
            'identifier_type' => Commodity::class,
            'identifier' => $this->faker->numerify('#################'),
            'mode' => UserPanelService::CHARGE_MODE_ONCE,
        ]];
        $user = [
            'id' => $this->faker->numberBetween(80000, 100000),
            'username' => $this->faker->word(),
            'email' => $this->faker->email(),
            'state' => 'active'
        ];
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                "code" => 200,
                "message" => "OK",
                "data" => $user
            ]))
        ]);
        $result = $userService->pay(
            (object)$user,
            1,
            UserPanelService::CHARGE_MODE_ONCE,
            $details,
            $amount,
            Warehouse::CURRENCY_USD
        );
        $this->assertEquals($result, $user);
    }
    /**
     * 用户面板修用户充值
     * @group Unit/Services
     */
    public function testUserPanelChargeSuccess()
    {
        $amount = $this->faker->randomFloat(2, 1, 100);
        $user = [
            'id' => $this->faker->numberBetween(80000, 100000),
            'username' => $this->faker->word(),
            'email' => $this->faker->email(),
            'state' => 'active'
        ];
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                "code" => 200,
                "message" => "OK",
                "data" => $user
            ]))
        ]);
        $result = $userService->charge(
            (object)$user,
            $amount,
            Warehouse::CURRENCY_USD,
        );
        $this->assertEquals($result, $user);
    }

    /**
     * 成功从用户面板获取费用名目
     * @test
     * @group Unit/Services
     */
    public function testGetChargeNames()
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => $this->getChargeNamesMockData()])),
        ]);
        $result = $userService->getChargeNames();

        $this->assertEquals($this->getPrivateValue($userService, 'chargeNames'), $result);
        $this->assertEquals($this->getChargeNamesMockData(), $result);
    }

    /**
     * 费用名目从中文转成英文-成功
     * @test
     * @group Unit/Services
     */
    public function testToNameSuccess()
    {
        self::testGetChargeNames();

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => null])),
        ]);
        $result = $userService->toName('地址校验更改费');

        $this->assertEquals('ADDRESS_CHARGE', $result);
    }

    /**
     * 费用名目从中文转成英文-失败
     * @test
     * @group Unit/Services
     */
    public function testToNameFail()
    {
        self::testGetChargeNames();

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => null])),
        ]);
        $result = $userService->toName('地址校验更改费哈');

        $this->assertEquals(null, $result);
    }
    /**
     * 用户面板获取卡车扣费详情
     * @group Unit/Services
     */
    public function testUserPanelGetTruckChargeSuccess()
    {
        $data = [
            "id" => 1,
            "name" => "TRUCK/CHASSIS",
            "warehouse_id" => "0",
            "mode" => "truck_delivery",
            'config' => [ 'value' => $this->faker->numberBetween(1, 100)]
        ];
        $defaultItems = config('truck_delivery_charge');
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                'data' => [$data]
            ])),
        ]);
        $result = $userService->getTruckChargesWithDefault($defaultItems, 80000, 0, 'truck_delivery');
        for ($i = 0; $i < count($defaultItems); $i++) {
            $item = $result[$i];
            if ($item['name'] == $data['name']) {
                $this->assertEquals($item['price'], $data['config']['value']);
            } else {
                $defaultItem = $defaultItems[$i];
                $this->assertEquals($item['price'], $defaultItem['price']);
            }
        }
    }
    /**
     * 用户面板获取卡车扣费详情 - 用户面板未配置特殊项
     * @group Unit/Services
     */
    public function testUserPanelGetTruckChargeWithEmptySuccess()
    {
        $defaultItems = config('truck_delivery_charge');
        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode([
                'data' => []
            ])),
        ]);
        $result = $userService->getTruckChargesWithDefault($defaultItems, 80000, 0, 'truck_delivery');
        $this->assertEquals($defaultItems, $result);
    }


    public function testGetDiscount()
    {
        $mockDiscount = [ // mock 面板返回的折扣值
            'T_LRG' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_STD' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
            'T_Oversize' => [
                '(0-30' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                '(30-60' => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(60-90" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(90-120" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(120-180" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(180-360" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
                "(360-99999999999)" => sprintf("%.2f", mt_rand() / mt_getrandmax()),
            ],
        ];
        $this->mock("user_panel", function ($mock) use ($mockDiscount) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getDiscount')->withAnyArgs()->andReturn($mockDiscount);
        });

        $user_panel = app('user_panel');
        $result = $user_panel->getDiscount(
            80000,
            1,
            UserPanelService::DISCOUNT_TYPE_DEFAULT,
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_CARGO
        );
        $this->assertEquals($mockDiscount, $result);
    }

    /**
     * 用户面板获取出库单折扣类型映射
     * @group Unit/Services
     */
    public function testGetShippingOrderDiscountTypeMapSuccess()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        // 一件代发
        $outboundOrder = factory(OutboundOrder::class)->create(['order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER]);
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_OUTBOUND_ORDER, UserPanelService::getDiscountTypeMap($outboundOrder));
        // 三方上传
        $customerLabel = factory(OutboundOrder::class)->create(['order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_CUSTOMER_LABEL, UserPanelService::getDiscountTypeMap($customerLabel));
        // 三方直连
        $billToThird = factory(OutboundOrder::class)->create(['order_type' => OutboundOrder::TYPE_BILL_TO_THIRD]);
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_BILL_TO_THIRD, UserPanelService::getDiscountTypeMap($billToThird));
        // 批量转运
        $transfer = factory(OutboundOrder::class)->create(['order_type' => OutboundOrder::TYPE_TRANSFER]);
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_TRANSFER, UserPanelService::getDiscountTypeMap($transfer));
        // 退件
        $returnOrder = factory(ReturnOrder::class)->create();
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_RETURN_ORDER, UserPanelService::getDiscountTypeMap($returnOrder));
    }
    /**
     * 用户面板获取储位折扣类型
     * @group Unit/Services
     */
    public function testGetStorageDiscountTypeMapSuccess()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        // 普通储位
        $parentDefault = factory(PutawayWarehouseStorageBatch::class)->create(['source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY]);
        $batchDefault = factory(PutawayWarehouseCommodityBatch::class)->create(['parent_batch_id' => $parentDefault->id]);
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_NORMAL_STORAGE, UserPanelService::getDiscountTypeMap($batchDefault));
        // 退仓储位
        $parentReturn = factory(PutawayWarehouseStorageBatch::class)->create(['source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY]);
        $batchReturn = factory(PutawayWarehouseCommodityBatch::class)->create(['parent_batch_id' => $parentReturn->id]);
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_RETURN_PLAN_STORAGE, UserPanelService::getDiscountTypeMap($batchReturn));
        // 批量转运储位
        $transport = factory(WarehouseStorageHistory::class)->create(['type' => 'transport_box']);
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_DEFAULT, UserPanelService::getDiscountTypeMap($transport));
    }
    /**
     * 用户面板获取其他折扣类型
     * @group Unit/Services
     */
    public function testGetOtherDiscountTypeMapSuccess()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        // 头程
        $entry = factory(InboundOrder::class)->create();
        $this->assertEquals(UserPanelService::DISCOUNT_TYPE_DEFAULT, UserPanelService::getDiscountTypeMap($entry));
    }

    /**
     * 用户面板获取额外扣费名目成功
     * @group Unit/Services
     */
    public function testGetSurchargeNamesSuccess()
    {
        $mockSurchargeNames = [
            'outbound_order' => [
                [
                    'key' => 'SHIPPING',
                    'name' => '运费',
                    'type' => 'outbound_order'
                ],
                [
                    'name' => 'HANDLE',
                    'chinese_name' => '处理费',
                    'type' => 'outbound_order'
                ]
            ]
        ];

        $userService = $this->mockUserServiceWithResponse([
            new Response(200, [], json_encode(['data' => $mockSurchargeNames])),
        ]);

        $result = $userService->getSurchargeNames();

        $this->assertEquals($mockSurchargeNames, $result);
    }

    /**
     * 用户面板获取额外扣费名目失败抛异常
     * @group Unit/Services
     */
    public function testGetSurchargeNamesFailWithException()
    {
        $userService = $this->mockUserServiceWithResponse([
            new Response(400, [], json_encode(['message' => 'Bad Request'])),
        ]);

        $this->expectException(LogicException::class);
        $userService->getSurchargeNames();
    }
}
// @codingStandardsIgnoreEnd
