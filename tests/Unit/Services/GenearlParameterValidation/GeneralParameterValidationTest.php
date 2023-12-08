<?php

namespace GenearlParameterValidation;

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

    public $testDataList = [
        'success' => [
            null, // 某些情况下需要清楚 tracking_no，所有为null也可以通过校验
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
        foreach ($this->testDataList['success'] as $trackingNo) {
            factory(OutboundOrder::class)->create([
                'tracking_no' => $trackingNo,
            ]);
            $this->assertTrue(true);
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
            try {
                factory(OutboundOrder::class)->create([
                    'tracking_no' => $trackingNo,
                ]);
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }
        // 测试更新
        $outboundOrder = factory(OutboundOrder::class)->create([
            'tracking_no' => '',
        ]);
        foreach ($this->testDataList['success'] as $trackingNo) {
            $outboundOrder->tracking_no = $trackingNo;
            $outboundOrder->save();
            $this->assertTrue(true);
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
            try {
                $outboundOrder->tracking_no = $trackingNo;
                $outboundOrder->save();
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }

        // ------------------- 测试BulkOutboundOrderDeliveryBox模型 -------------------
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'reference_1' => 'reference_1',
            'reference_2' => '',
        ]);
        // 测试创建
        foreach ($this->testDataList['success'] as $trackingNo) {
            factory(BulkOutboundOrderDeliveryBox::class)->create([
                'tracking_no' => $trackingNo,
                'delivery_id' => $delivery->id,
            ]);
            $this->assertTrue(true);
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
            try {
                factory(BulkOutboundOrderDeliveryBox::class)->create([
                    'tracking_no' => $trackingNo,
                    'delivery_id' => $delivery->id,
                ]);
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }
        // 测试更新
        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'tracking_no' => '',
            'delivery_id' => $delivery->id,
        ]);
        foreach ($this->testDataList['success'] as $trackingNo) {
            $bulkOutboundOrderDeliveryBox->tracking_no = $trackingNo;
            $bulkOutboundOrderDeliveryBox->save();
            $this->assertTrue(true);
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
            try {
                $bulkOutboundOrderDeliveryBox->tracking_no = $trackingNo;
                $bulkOutboundOrderDeliveryBox->save();
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }

        // ------------------- 测试ReturnOrder模型 -------------------
        // 测试创建
        foreach ($this->testDataList['success'] as $trackingNo) {
            factory(ReturnOrder::class)->create([
                'tracking_no' => $trackingNo,
            ]);
            $this->assertTrue(true);
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
            try {
                factory(ReturnOrder::class)->create([
                    'tracking_no' => $trackingNo,
                ]);
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
        }
        // 测试更新
        $returnOrder = factory(ReturnOrder::class)->create([
            'tracking_no' => '',
        ]);
        foreach ($this->testDataList['success'] as $trackingNo) {
            $returnOrder->tracking_no = $trackingNo;
            $returnOrder->save();
            $this->assertTrue(true);
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
            try {
                $returnOrder->tracking_no = $trackingNo;
                $returnOrder->save();
            } catch (\Exception $e) {
                $this->assertEquals('跟踪号只能是数字或字母的组合', $e->getMessage());
            }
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

        foreach ($this->testDataList['success'] as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                ]
            );
            $response->assertStatus(200);
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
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

        $url = route('admin.bulk-outbound-order-deliveries.batch-upload-tracking', [
            'id' => $delivery->id,
        ]);
        $success = $this->testDataList['success'];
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
        foreach ($this->testDataList['fails'] as $trackingNo) {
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

        foreach ($this->testDataList['success'] as $trackingNo) {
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
        foreach ($this->testDataList['fails'] as $trackingNo) {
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

        $url = route('bulk.outbound-order-deliveries.batch-upload-tracking', [
            'id' => $delivery->id,
        ]);
        $success = $this->testDataList['success'];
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
        foreach ($this->testDataList['fails'] as $trackingNo) {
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

        $url = "/bulk-service/outbound-order-delivery-boxes/{$bulkOutboundOrderDeliveryBox->id}";
        $success = $this->testDataList['success'];
        foreach ($success as $trackingNo) {
            $response = $this->signIn($user)->patchJson(
                $url,
                [
                    'tracking_number' => $trackingNo,
                ]
            );
            $response->assertOk();
        }
        foreach ($this->testDataList['fails'] as $trackingNo) {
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
}
