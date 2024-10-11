<?php

namespace GenearlParameterValidation;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Commodity;
use App\OutboundOrder;
use App\ReturnOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class GeneralParameterValidationTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;
    use WithFaker;

    public static $testDataList = [
        'success' => [
            null, // 某些情况下需要清除 tracking_no，所有为null也可以通过校验
            '', // 空的不验证
            '123456', // 纯数字
            'abcdef', // 纯字母
            '123abc', // 数字字母组合
            'abc123', // 数字字母组合
            'a1b2c3', // 数字字母组合
            '1a2b3c', // 数字字母组合
        ],
        'fails' => [
            '123abc@', // 数字字母组合，包含特殊字符
            '1.22.3', // 数字组合，包含特殊字符
            'z 23b s',// 带空格也不行
        ],
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * 首先是 模型的保存更新验证，查看在保存更新的时候，验证是否能够正常触发
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-01
     * @return void
     */
    public function testSavingValidate()
    {
        // ------------------- 测试OutboundOrder模型 -------------------
        // 测试创建
        foreach (self::$testDataList['success'] as $trackingNo) {
            factory(OutboundOrder::class)->create([
                'tracking_no' => $trackingNo,
            ]);
            $this->assertTrue(true);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            try {
                factory(OutboundOrder::class)->create([
                    'tracking_no' => $trackingNo,
                ]);
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }

        // ------------------- 测试BulkOutboundOrderDeliveryBox模型 -------------------
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'reference_1' => 'reference_1',
            'reference_2' => '',
        ]);
        // 测试创建
        foreach (self::$testDataList['success'] as $trackingNo) {
            factory(BulkOutboundOrderDeliveryBox::class)->create([
                'tracking_no' => $trackingNo,
                'delivery_id' => $delivery->id,
            ]);
            $this->assertTrue(true);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            try {
                factory(BulkOutboundOrderDeliveryBox::class)->create([
                    'tracking_no' => $trackingNo,
                    'delivery_id' => $delivery->id,
                ]);
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }

        // ------------------- 测试ReturnOrder模型 -------------------
        // 测试创建
        foreach (self::$testDataList['success'] as $trackingNo) {
            factory(ReturnOrder::class)->create([
                'tracking_no' => $trackingNo,
            ]);
            $this->assertTrue(true);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            try {
                factory(ReturnOrder::class)->create([
                    'tracking_no' => $trackingNo,
                ]);
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }
    }

    /**
     * 单独给某个箱子更新tracking_no的时候，验证是否能够正常触发
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-09
     */
    public function testBulkOutboundDeliveryBoxes()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $url = route('admin.outbound-order-delivery-boxes.upload-tracking', [
            'id' => $box->id,
        ]);
        foreach (self::$testDataList['success'] as $trackingNo) {
            $response = $this->adminSignIn()->patchJson(
                $url,
                [
                    'tracking_no' => $trackingNo,
                ]
            );
            $response->assertOk();
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->adminSignIn()->patchJson(
                $url,
                [
                    'tracking_no' => $trackingNo,
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * v1 接口通过tracking修改订单信息
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-10
     */
    public function testV1UpdateTracking()
    {
        $user = User::query()->find(80000);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);

        $url = route('api.v1.bulk-OutboundOrders.updateTracking');
        $success = self::$testDataList['success'];
        // 此请求有对 为空的情况做了特殊处理，所以需要去掉
        unset($success[0], $success[1]);
        foreach ($success as $trackingNo) {
            factory(BulkOutboundOrderDeliveryBox::class)->create([
                'delivery_id' => $delivery->id,
                'tracking_no' => $trackingNo,
            ]);
            $response = $this->apiSignIn($user)->post(
                $url,
                [
                    'tracking_no' => $trackingNo,
                ]
            );
            $response->assertOk();
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->apiSignIn($user)->post(
                $url,
                [
                    'tracking_no' => $trackingNo,
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * bulk-service 修改订单信息
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-12
     */
    public function testBulkServiceUpdateOrder()
    {
        $user = User::query()->find(80000);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => 'customer_label',
            'warehouse_id' => 1,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'tracking_no' => '123',
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);

        $url = route('home.outbound-orders.update', [
            'outbound_order' => $order->id,
        ]);
        $success = self::$testDataList['success'];
        // 此请求有对 为空的情况做了特殊处理，所以需要去掉
        unset($success[0], $success[1]);
        foreach ($success as $trackingNo) {
            $request = [
                'warehouse_id' => 1,
                'type' => 'customer_label',
                'boxes' => [
                    [
                        'tracking_no' => $trackingNo,
                        'label_image_base64' => 'zxczxc',
                        'items' => [
                            [
                                'id' => $bulkCommodity->id,
                                'count' => 1,
                            ]
                        ]
                    ]
                ],
            ];
            $response = $this->signIn($user)->patchJson(
                $url,
                $request
            );
            $content = json_decode($response->content(), true);
            $response->assertOk();
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $request = [
                'warehouse_id' => 1,
                'orderType' => 'customer_label',
                'boxes' => [
                    [
                        'tracking_no' => $trackingNo,
                        'label_image_base64' => 'zxczxc',
                        'items' => [
                            [
                                'id' => $bulkCommodity->id,
                                'count' => 1,
                            ]
                        ]
                    ]
                ],
            ];
            $response = $this->signIn($user)->patchJson(
                $url,
                $request
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * v2 接口通过tracking修改订单信息
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-11
     */
    public function testV2UpdateTracking()
    {
        $user = User::query()->find(80000);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);

        $url = route('api.v2.bulk-OutboundOrders.updateTracking');
        $success = self::$testDataList['success'];
        // 此请求有对 为空的情况做了特殊处理，所以需要去掉
        unset($success[0], $success[1]);
        foreach ($success as $trackingNo) {
            factory(BulkOutboundOrderDeliveryBox::class)->create([
                'delivery_id' => $delivery->id,
                'tracking_no' => $trackingNo,
            ]);
            $response = $this->apiSignIn($user)->post(
                $url,
                [
                    'tracking_no' => $trackingNo,
                ]
            );
            $response->assertOk();
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->apiSignIn($user)->post(
                $url,
                [
                    'tracking_no' => $trackingNo,
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * 工单管理的时候，创建工单的时候，验证追踪号是否能够正常验证
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-13
     */
    public function testSupportTickets()
    {
        $user = User::query()->find(80000);

        $url = route('home.support-tickets.store');
        foreach (self::$testDataList['success'] as $trackingNo) {
            $response = $this->signIn($user)->postJson(
                $url,
                [
                    'title' => 'title',
                    'content' => 'content',
                    'images' => [],
                    'tracking_number' => $trackingNo,
                ]
            );
            $content = json_decode($response->content(), true);
            $response->assertStatus(200);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->signIn($user)->postJson(
                $url,
                [
                    'title' => 'title',
                    'content' => 'content',
                    'images' => [],
                    'tracking_number' => $trackingNo,
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * 尝试找出来所有创建小包出库订单的地方，看看创建tracking_no的时候，是否会触发验证
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-02
     */
    public function testOutboundUpdate()
    {
        $user = User::find(80000);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);

        $url = route('home.shipping-orders.update-order-manually', [
            'id' => $order->id,
            'orderType' => 'outbound',
        ]);

        foreach (self::$testDataList['success'] as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                ]
            );
            $response->assertStatus(200);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-03
     */
    public function testAdminBulkOutboundUpdateTracking()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'reference_1' => 'reference_1',
            'reference_2' => '',
        ]);

        $url = route('admin.outbound-order-deliveries.batch-upload-tracking', [
            'id' => $delivery->id,
        ]);
        $success = self::$testDataList['success'];
        // 此请求有对 为空的情况做了特殊处理，所以需要去掉
        unset($success[0], $success[1]);
        foreach ($success as $trackingNo) {
            $response = $this->adminSignIn()->patchJson(
                $url,
                [
                    'tracking_numbers' => implode(PHP_EOL, [$trackingNo]),
                ]
            );
            $response->assertOk();
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->adminSignIn()->patchJson(
                $url,
                [
                    'tracking_numbers' => implode(PHP_EOL, [$trackingNo]),
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * 尝试找出来所有创建小包出库订单的地方，看看创建tracking_no的时候，是否会触发验证
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-04
     */
    public function testAdminOutboundUpdate()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);

        $url = route('admin.shipping-orders.update-order-manually', [
            'id' => $order->id,
        ]);

        foreach (self::$testDataList['success'] as $trackingNo) {
            $response = $this->adminSignIn()->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                    'orderType' => 'outbound',
                    'updateType' => 'tracking',
                ]
            );
            $response->assertStatus(200);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->adminSignIn()->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                    'orderType' => 'outbound',
                    'updateType' => 'tracking',
                ]
            );
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
            $response->assertStatus(400);
        }
    }

    /**
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-05
     */
    public function testBulkOutboundUpdateTracking()
    {
        $user = User::find(80000);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'reference_1' => 'reference_1',
            'reference_2' => '',
        ]);

        $url = route('home.outbound-order-deliveries.batch-upload-tracking', [
            'id' => $delivery->id,
        ]);
        $success = self::$testDataList['success'];
        // 此请求有对 为空的情况做了特殊处理，所以需要去掉
        unset($success[0], $success[1]);
        foreach ($success as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_numbers' => implode(PHP_EOL, [$trackingNo]),
                ]
            );
            $response->assertOk();
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_numbers' => implode(PHP_EOL, [$trackingNo]),
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-06
     */
    public function testBulkOutboundOrderDeliveryBoxesUpdate()
    {
        $user = User::find(80000);
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'reference_1' => 'reference_1',
            'reference_2' => '',
        ]);
        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'tracking_no' => '',
            'delivery_id' => $delivery->id,
        ]);

        $url = "/home/outbound-order-delivery-boxes/{$bulkOutboundOrderDeliveryBox->id}";
        $success = self::$testDataList['success'];
        foreach ($success as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                ]
            );
            $response->assertOk();
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                ]
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('跟踪号只能是数字或字母的组合', $content['message']);
        }
    }

    /**
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-07
     */
    public function testV1BulkOutboundOrders()
    {
        $user = User::query()->find(80000);
        $url = route('api.v1.bulk-OutboundOrders.store');
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        // 主要验证前半段的参数验证是否准确，后续由于没有传label_image 所以会报一个 422的错误，
        // 报了这个错误说明前面的验证通过了
        $success = self::$testDataList['success'];
        // 此请求有对 为空的情况做了特殊处理，所以需要去掉
        unset($success[0], $success[1]);
        foreach ($success as $trackingNo) {
            $requestData = [
                'warehouse_id' => 1,
                'erp_name' => 'sishun',
                'erp_order_id' => mt_rand(100000, 999999),
                'type' => 'wayfair',
                'boxes' => [
                    [
                        'tracking_no' => $trackingNo,
                        'label_image_base64' => null,
                        'items' => [
                            [
                                'id' => $bulkCommodity->id,
                                'count' => 1,
                            ]
                        ]
                    ]
                ],
            ];
            $response = $this->apiSignIn($user)->postJson($url, $requestData);
            $response->assertStatus(422);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $requestData = [
                'warehouse_id' => 1,
                'erp_name' => 'sishun',
                'erp_order_id' => mt_rand(100000, 999999),
                'type' => 'wayfair',
                'boxes' => [
                    [
                        'tracking_no' => $trackingNo,
                        'label_image_base64' => null,
                        'items' => [
                            [
                                'id' => $bulkCommodity->id,
                                'count' => 1,
                            ]
                        ]
                    ]
                ],
            ];
            $response = $this->apiSignIn($user)->postJson($url, $requestData);
            $response->assertStatus(400);
        }
    }

    /**
     * @test
     * @group GeneralParameterValidationTest
     * @group GeneralParameterValidationTest-08
     */
    public function testV2BulkOutboundOrdersStoreCustomerLabel()
    {
        $url = route('api.v2.bulk-OutboundOrders.storeCustomerLabel');
        $user = User::query()->find(80000);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);

        $requestData = [
            'warehouse_id' => 1,
            'erp_name' => 'sishun',
            'erp_order_id' => mt_rand(100000, 999999),
            'type' => 'customer_label',
            'boxes' => [
                [
                    'tracking_no' => '123123',
                    'label_image_base64' => null,
                    'items' => [
                        [
                            'id' => $bulkCommodity->id,
                            'count' => 1,
                        ]
                    ]
                ]
            ],
        ];

        // 主要验证前半段的参数验证是否准确，后续由于没有传label_image 所以会报一个 422的错误，
        // 报了这个错误说明前面的验证通过了
        $success = self::$testDataList['success'];
        // 此请求有对 为空的情况做了特殊处理，所以需要去掉
        unset($success[0], $success[1]);
        foreach ($success as $trackingNo) {
            $requestData = [
                'warehouse_id' => 1,
                'erp_name' => 'sishun',
                'erp_order_id' => mt_rand(100000, 999999),
                'type' => 'customer_label',
                'boxes' => [
                    [
                        'tracking_no' => $trackingNo,
                        'label_image_base64' => null,
                        'items' => [
                            [
                                'id' => $bulkCommodity->id,
                                'count' => 1,
                            ]
                        ]
                    ]
                ],
            ];
            $response = $this->apiSignIn($user)->postJson($url, $requestData);
            $response->assertStatus(422);
        }
        foreach (self::$testDataList['fails'] as $trackingNo) {
            $requestData = [
                'warehouse_id' => 1,
                'erp_name' => 'sishun',
                'erp_order_id' => mt_rand(100000, 999999),
                'type' => 'customer_label',
                'boxes' => [
                    [
                        'tracking_no' => $trackingNo,
                        'label_image_base64' => null,
                        'items' => [
                            [
                                'id' => $bulkCommodity->id,
                                'count' => 1,
                            ]
                        ]
                    ]
                ],
            ];
            $response = $this->apiSignIn($user)->postJson($url, $requestData);
            $response->assertStatus(400);
        }
    }
}
