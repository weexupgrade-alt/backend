<?php

namespace Tests\Api\V3;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Http\Controllers\Api\V3\GeometryExternallyController;
use App\OrderAddress;
use App\OutboundOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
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
     * @group testMeasureUploadPost2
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
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'type' => 'updateCommodities']);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT);
        //扫描出库回调长宽高实重
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => $order->orderId,
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => $order->orderId, 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        //检查state_table 里面是否有scan_measurement_at这个值
        $this->assertNotNull($order->state_table['scan_measurement_at']);
        //如果不传type
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'tracking' => $order->orderId,
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(400);
        $response->assertJson(['message' => 'type 字段必须填写']);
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
            'tracking_no' => 'PAGM123456789',
            'shipping_channel_key' => 'FedEx_GRD_LARGE'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => 'PAGM123456789',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => 'PAGM123456789', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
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
            'tracking_no' => '1Z1234567890123456',
            'shipping_channel_key' => 'FedEx_GRD_LARGE'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '1Z1234567890123456',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '1Z1234567890123456', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);

        // 错误的情况
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '1Z123456789012345',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(422);
        $response->assertJson(['message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。"]);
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
            'tracking_no' => '4433923469037392220676',
            'shipping_channel_key' => 'FedEx_GRD_LARGE'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '420922364433923469037392220676',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '420922364433923469037392220676', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);

        // 错误的情况
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'    => 'scanOutboundOrder',
            'tracking' => '42012345678901234567890123456',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(422);
        $response->assertJson(['message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。"]);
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
            'tracking_no'  => '345678901234',
            'shipping_channel_key' => 'FedEx_GRD_LARGE'
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '1234567890123456789012345678901234',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '1234567890123456789012345678901234', 'type' => 'scanOutboundOrder']);
        //检查订单是否更新
        $order = OutboundOrder::find($order->id);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);

        // 错误的情况
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '12345678901234567890123456789012345',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(422);
        $response->assertJson(['message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。"]);
    }

    /**
     * test 创建三方直连 Fedex_GRD_LARGE 渠道订单 几何设备接口上传
     */
    public function testCreateFedexGRDBillToThirdLargeOrder()
    {
        $token = collect(config('services.geometry.api_for_token'))->random();
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'scan_order_at' => Carbon::now(),
            'bill_third_party_account' => '1234567890',
            'bill_third_party_postal_code' => '1234567890',
            'tracking_no' => '1234567890123456789012345678901234',
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '1234567890123456789012345678901234',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '1234567890123456789012345678901234', 'type' => 'scanOutboundOrder']);
    }

    /**
     * test 创建三方上传 Fedex_GRD_LARGE 渠道订单 几何设备接口上传
     */
    public function testCreateFedexGRDCustomerLargeOrder()
    {
        $token = collect(config('services.geometry.api_for_token'))->random();
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'tracking_no' => '1234567890123456789012345678901234',
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT);
        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '1234567890123456789012345678901234',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'tracking' => '1234567890123456789012345678901234', 'type' => 'scanOutboundOrder']);

        // tracking 搜索，半年之前的订单
        $order->created_at = Carbon::now()->subMonths(7);
        $order->save();

        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '1234567890123456789012345678901234',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);

        $response->assertStatus(422);
        $response->assertExactJson([
                "message" => "未找到订单记录",
                "code" => 0
        ]);

        // 订单所属仓库与当前登录用户仓库不一致
        $order->created_at = Carbon::now();
        $order->warehouse_id = $order->warehouse_id + 1;
        $order->save();

        $response = $this->withHeaders([
            'token' => $token
        ])->postJson("/api/v3/measure-upload-post", [
            'type'     => 'scanOutboundOrder',
            'tracking' => '1234567890123456789012345678901234',
            'weight'  => 1.001,
            'length'  => 1.1,
            'width'   => 1.2,
            'height'  => 1.3,
        ]);
        $response->assertStatus(422);

        $response->assertExactJson([
                "message" => "订单所属仓库与当前登录管理员的仓库不一致，禁止操作",
                "code" => 0
        ]);
    }

    /**
     * 验证 query 切割
     * queryType    输入    预期输出
     * query1（原文输出）    1234567890123456789012345678901234    1234567890123456789012345678901234
     * query2（USPS 420 开头 + 30 位）「截后22位」    420922364433923469037392220676    4433923469037392220676
     * query2（USPS 420 开头 + 34 位）「截后26位」    4209223644339234690373922206761234    44339234690373922206761234
     * query2（FedEx 34 位数字）「截后 12位」    1234567890123456789012345678901234    345678901234
     * query2（FedEx 22 位数字）「截后15位」    1234567890123456789012    890123456789012
     * query3（34 位 Tracking）「截取后12位到24位（从下标1开始，不包括24位）」    1234567890123456789012345678901234    234567890123
     * query3（USPS 420 开头 + 34 位）「34位，截取后22位 」    4209223644339234690373922206761308    9234690373922206761308
     */
    public function testProcessTracking()
    {
        // string =420922364433923469037392220676
        // query1 = 420922364433923469037392220676
        // query2 = 4433923469037392220676
        $test1 = Helper::formatTracking('420922364433923469037392220676');
        $this->assertEquals('420922364433923469037392220676', $test1['originalTrackingNo']);
        $this->assertEquals('4433923469037392220676', $test1['formatedTrackingNo']);
        // string = 4209223644339234690373922206761234
        // query1 = 4209223644339234690373922206761234
        // query2 = 44339234690373922206761234
        // query3 = 9234690373922206761234
        $test2 = Helper::formatTracking('4209223644339234690373922206761234');
        $this->assertEquals('4209223644339234690373922206761234', $test2['originalTrackingNo']);
        $this->assertEquals('44339234690373922206761234', $test2['formatedTrackingNo']);
        $this->assertEquals('9234690373922206761234', $test2['extra']);
        // 1234567890123456789012345678901234
        // query2 = 345678901234
        // query3 = 234567890123
        $test3 = Helper::formatTracking('1234567890123456789012345678901234');
        $this->assertEquals('345678901234', $test3['formatedTrackingNo']);
        $this->assertEquals('234567890123', $test3['extra']);
        // 1234567890123456789012
        // query2 = 890123456789012
        $test4 = Helper::formatTracking('1234567890123456789012');
        $this->assertEquals('890123456789012', $test4['formatedTrackingNo']);
        // 4209223644339234690373922206761308
        // query2 = 44339234690373922206761308
        // query3 = 9234690373922206761308
        $test5 = Helper::formatTracking('4209223644339234690373922206761308');
        $this->assertEquals('44339234690373922206761308', $test5['formatedTrackingNo']);
        $this->assertEquals('9234690373922206761308', $test5['extra']);
    }
}
// @codingStandardsIgnoreEnd
