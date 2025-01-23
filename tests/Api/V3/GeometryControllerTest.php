<?php

namespace Tests\Api\V3;

use App\Commodity;
use App\Models\WarehouseBindChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class GeometryControllerTest extends FeatureTestCase
{
    use \phpmock\phpunit\PHPMock;
    use WithFaker;
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    /**
     * User: Yan
     * DateTime: 2024/11/6
     * @return void
     * @group testMeasureUploadPost
     * 几何回调接口-修改产品信息
     */
    public function testMeasureUploadPost()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => 80000, 'barcode' => 123456789]);
        $token = collect(config('services.geometry.api_for_token'))->random();
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'updateCommodities',
            'barcode' => $commodity->barcode,
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'type' => 'updateCommodities']);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        //扫描出库回调长宽高实重
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => $order->orderId,
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => $order->orderId, 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        $this->assertNotNull($order->scan_order_at);
        //检查state_table 里面是否有scan_measurement_at这个值
        $this->assertNotNull($order->state_table['scan_measurement_at']);
        //如果不传type
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'tracking' => $order->orderId,
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(400);
        $response->assertJson(['message' => 'type is required']);
    }

    /**
     * 测试 scanOutboundOrder 类型下 定义符合要求的规则 PAGM
     */
    public function testScanOutboundOrder()
    {
        $token = collect(config('services.geometry.api_for_token'))->random();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'tracking_no' => 'PAGM123456789'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => 'PAGM123456789',
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => 'PAGM123456789', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        $this->assertNotNull($order->scan_order_at);
    }

    /**
     * 测试 scanOutboundOrder 类型下 定义符合要求的规则 以 "1Z" 开头 且长度18位
     */
    public function testScanOutboundOrder1Z()
    {
        $token = collect(config('services.geometry.api_for_token'))->random();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'tracking_no' => '1Z1234567890123456'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '1Z1234567890123456',
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '1Z1234567890123456', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        $this->assertNotNull($order->scan_order_at);

        // 错误的情况
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '1Z123456789012345',
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(422);
        $response->assertJson(['message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。"]);
    }

    /**
     * 测试 scanOutboundOrder 类型下 定义符合要求的规则 以 "420" 开头 且长度30位 「截后22位」
     * @group testScanOutboundOrder420
     */
    public function testScanOutboundOrder420()
    {
        $token = collect(config('services.geometry.api_for_token'))->random();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'tracking_no' => '4433923469037392220676'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '420922364433923469037392220676',
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '420922364433923469037392220676', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        $this->assertNotNull($order->scan_order_at);

        // 错误的情况
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '42012345678901234567890123456',
            'weight'  => $this->faker->randomNumber(2),
            'length'  => $this->faker->randomNumber(2),
            'width'   => $this->faker->randomNumber(2),
            'height'  => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(422);
        $response->assertJson(['message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。"]);
    }

    /**
     * 测试 scanOutboundOrder 类型下 定义符合要求的规则 仅包含数字 且长度34位 「截后 12位」
     * @group testScanOutboundOrderNumber34
     */
    public function testScanOutboundOrderNumber34()
    {
        $token = collect(config('services.geometry.api_for_token'))->random();
        $order = factory(OutboundOrder::class)->create([
            'user_id'      => 80000,
            'warehouse_id' => 1,
            'tracking_no'  => '345678901234'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '1234567890123456789012345678901234',
            'weight'   => $this->faker->randomNumber(2),
            'length'   => $this->faker->randomNumber(2),
            'width'    => $this->faker->randomNumber(2),
            'height'   => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '1234567890123456789012345678901234', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        $this->assertNotNull($order->scan_order_at);

        // 错误的情况
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '12345678901234567890123456789012345',
            'weight'   => $this->faker->randomNumber(2),
            'length'   => $this->faker->randomNumber(2),
            'width'    => $this->faker->randomNumber(2),
            'height'   => $this->faker->randomNumber(2),
        ]);
        $response->assertStatus(422);
        $response->assertJson(['message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。"]);
    }
}
