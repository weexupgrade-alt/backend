<?php

namespace Tests\Commands\Sys\Tiktok;

use App\Commodity;
use App\Console\Commands\Sys\Tiktok\DispatchOrders;
use App\Jobs\Tiktok\BulkOrderConfirmStatus;
use App\Jobs\Tiktok\OrderConfirmStatus;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use phpmock\phpunit\PHPMock;
use Tests\FeatureTestCase;
use Tests\Traits\TiktokUtil;
use Imagick;

class DispatchOrdersTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;
    use TiktokUtil;
    use PHPMock;

    private $userConfig;
    private $shopInfo;
    private $tkWarehouseId;
    private $warehouse;
    private $skuMap;
    private $commodity;
    private $mock;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $this->userConfig = factory(TkPullOrderUserConfig::class)->create();
        $this->shopInfo = $this->userConfig->thirdPartyShopInfo;
        $this->tkWarehouseId = $this->faker->randomNumber(9, true);
        $this->warehouse = Warehouse::first();
        $this->shopInfo->tk_warehouse_map = [$this->tkWarehouseId => $this->warehouse->code];
        $this->shopInfo->save();
        $this->commodity = factory(Commodity::class)->create([
            'user_id' => $this->userConfig->user_id,
            'height' => 10,
            'width' => 10,
            'length' => 10,
            'weight' => 10,
        ]);
        $this->skuMap = factory(ThirdPartyShopCommodityMap::class)->create([
            'user_id'                  => $this->userConfig->user_id,
            'third_party_shop_info_id' => $this->shopInfo->id,
            'local_sku_id'             => $this->commodity->id,
            'local_seller_sku'         => $this->commodity->SKU
        ]);
        // 绑定可用渠道
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $this->warehouse->id, 'channel_key' => 'UPS_GRD']);
        // Mock Imagick
        $this->mock(Imagick::class, function (MockInterface $mock) {
            $mock->shouldReceive('readImageBlob')->withAnyArgs();
            $mock->shouldReceive('setResolution')->withAnyArgs();
            $mock->shouldReceive('rotateImage')->withAnyArgs();
            $mock->shouldReceive('resizeImage')->withAnyArgs();
            $mock->shouldReceive('setImageCompressionQuality')->withAnyArgs();
            $mock->shouldReceive('getImageBlob')->withAnyArgs()->andReturn('label-image-data');
            $mock->shouldReceive('clear');
            $mock->shouldReceive('destroy');
        });
        // Mock App\Helper 中的 curl
        $curl = $this->getFunctionMock('\App', 'curl_exec');
        $curl->expects($this->any())->willReturn('%PDF-1.4');
    }

    /**
     * @group Tiktok
     * 测试从TK订单创建一件代发 - 成功
     */
    public function testDispatchOrdersSuccess()
    {
        Queue::fake();
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'third_party_shop_info_id' => $this->shopInfo->id,
            'user_id' => $this->userConfig->user_id,
            'tk_warehouse_id' => $this->tkWarehouseId,
            'warehouse_code' => $this->warehouse->code,
            'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
            'state' => TkOriginalOrder::STATE_UNDISTRIBUTED,
            'created_at' => now()->subHours(2)->timestamp,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'status' => TkOriginalOrder::AWAITING_SHIPMENT,
                    'split_or_combine_tag' => '',
                    "recipient_address" => $this->generateOrderAddress(['postal_code' => '90036']),
                    'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
                    'line_items' => [ $this->generateOrderItem([
                        'sku_id' => $this->skuMap->third_party_sku_id
                    ])]
                ])
            ]]]), 200)
        ]) ;
        $this->assertEquals(0, OutboundOrder::where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER)->count());
        $job = new DispatchOrders();
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_DISTRIBUTED, $tkOrder->refresh()->state);
        $this->assertEquals(1, OutboundOrder::where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER)->count()); // 创建一件出库单
        Queue::assertPushedOn('tiktok:order-confirm-status', OrderConfirmStatus::class);
    }

    /**
     * @group Tiktok
     * 测试从TK订单创建一件代发 - 失败
     */
    public function testDispatchOrdersFail()
    {
        Queue::fake();
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'third_party_shop_info_id' => $this->shopInfo->id,
            'user_id' => $this->userConfig->user_id,
            'tk_warehouse_id' => $this->tkWarehouseId,
            'warehouse_code' => $this->warehouse->code,
            'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
            'state' => TkOriginalOrder::STATE_UNDISTRIBUTED,
            'created_at' => now()->subHours(2)->timestamp,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'status' => TkOriginalOrder::AWAITING_SHIPMENT,
                    'split_or_combine_tag' => 'split',
                    'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
                    "recipient_address" => $this->generateOrderAddress(['postal_code' => '90036']),
                    'line_items' => [ $this->generateOrderItem([
                        'sku_id' => $this->skuMap->third_party_sku_id
                    ])]
                ])
            ]]]), 200)
        ]) ;
        $this->assertEquals(0, OutboundOrder::where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER)->count());
        $job = new DispatchOrders();
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_UNDISTRIBUTED, $tkOrder->refresh()->state);
        $this->assertEquals(0, OutboundOrder::where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER)->count()); // 未创建一件出库单
        Queue::assertNothingPushed();
    }

    /**
     * @group Tiktok
     * 测试从TK订单创建三方面单 - 成功
     */
    public function testDispatchCustomerLabelOrdersSuccess()
    {
        Queue::fake();
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'third_party_shop_info_id' => $this->shopInfo->id,
            'user_id' => $this->userConfig->user_id,
            'tk_warehouse_id' => $this->tkWarehouseId,
            'warehouse_code' => $this->warehouse->code,
            'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
            'state' => TkOriginalOrder::STATE_UNDISTRIBUTED,
            'created_at' => now()->subHours(2)->timestamp,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fakeSequence()
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_TIKTOK,
                    'status' => TkOriginalOrder::AWAITING_COLLECTION,
                    'shipping_provider' => 'TT Virtual UDP',
                    'split_or_combine_tag' => '',
                    'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
                    'line_items' => [ $this->generateOrderItem([
                        'sku_id' => $this->skuMap->third_party_sku_id
                    ])]
                ])
            ]]]), 200)
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => [
                "doc_url" => $this->faker->url(),
                "tracking_number"  => $this->faker->randomNumber(9)
            ]]), 200)
            ->whenEmpty(Http::response());

        $this->assertEquals(0, OutboundOrder::where('order_type', OutboundOrder::TYPE_CUSTOMER_LABEL)->count());
        $job = new DispatchOrders();
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_DISTRIBUTED, $tkOrder->refresh()->state, var_export($tkOrder->toArray(), true));
        $this->assertEquals(1, OutboundOrder::where('order_type', OutboundOrder::TYPE_CUSTOMER_LABEL)->count()); // 创建三方上传单
        Queue::assertPushedOn('tiktok:bulk-order-confirm-status', BulkOrderConfirmStatus::class);
    }

    /**
     * @group Tiktok
     * 测试从TK订单创建三方面单拆单 - 成功
     */
    public function testDispatchSplitCustomerLabelOrdersSuccess()
    {
        Queue::fake();
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'third_party_shop_info_id' => $this->shopInfo->id,
            'user_id' => $this->userConfig->user_id,
            'tk_warehouse_id' => $this->tkWarehouseId,
            'warehouse_code' => $this->warehouse->code,
            'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
            'state' => TkOriginalOrder::STATE_UNDISTRIBUTED,
            'created_at' => now()->subHours(2)->timestamp,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fakeSequence()
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_TIKTOK,
                    'status' => TkOriginalOrder::AWAITING_COLLECTION,
                    'shipping_provider' => 'TT Virtual UDP',
                    'split_or_combine_tag' => 'split',
                    'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
                    'line_items' => [
                        $this->generateOrderItem([
                            'sku_id' => $this->skuMap->third_party_sku_id
                        ]),
                        $this->generateOrderItem([
                            'sku_id' => $this->skuMap->third_party_sku_id
                        ]),
                    ]
                ])
            ]]]), 200)
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => [
                "doc_url" => $this->faker->url(),
                "tracking_number"  => $this->faker->randomNumber(9)
            ]]), 200)
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => [
                "doc_url" => $this->faker->url(),
                "tracking_number"  => $this->faker->randomNumber(9)
            ]]), 200)
            ->whenEmpty(Http::response());

        $this->assertEquals(0, OutboundOrder::where('order_type', OutboundOrder::TYPE_CUSTOMER_LABEL)->count());
        $job = new DispatchOrders();
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_DISTRIBUTED, $tkOrder->refresh()->state, var_export($tkOrder->toArray(), true));
        $this->assertEquals(2, OutboundOrder::where('order_type', OutboundOrder::TYPE_CUSTOMER_LABEL)->count()); // 创建三方上传单
        Queue::assertPushedOn('tiktok:bulk-order-confirm-status', BulkOrderConfirmStatus::class);
    }

    /**
     * @group Tiktok
     * 测试从TK订单创建三方面单合单 - 成功
     */
    public function testDispatchCombineCustomerLabelOrdersSuccess()
    {
        Queue::fake();
        $tk1 = factory(TkOriginalOrder::class)->create([
            'third_party_shop_info_id' => $this->shopInfo->id,
            'user_id' => $this->userConfig->user_id,
            'tk_warehouse_id' => $this->tkWarehouseId,
            'warehouse_code' => $this->warehouse->code,
            'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
            'state' => TkOriginalOrder::STATE_UNDISTRIBUTED,
            'created_at' => now()->subHours(2)->timestamp,
        ]);
        $tk2 = factory(TkOriginalOrder::class)->create([
            'third_party_shop_info_id' => $this->shopInfo->id,
            'user_id' => $this->userConfig->user_id,
            'tk_warehouse_id' => $this->tkWarehouseId,
            'warehouse_code' => $this->warehouse->code,
            'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
            'state' => TkOriginalOrder::STATE_UNDISTRIBUTED,
            'created_at' => now()->subHours(2)->timestamp,
            'packages' => $tk1->packages,
        ]);
        $this->assertEquals($tk1->packages, $tk2->packages);
        // 获取订单详情时的 Mock 数据
        Http::fakeSequence()
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tk1->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_TIKTOK,
                    'status' => TkOriginalOrder::AWAITING_COLLECTION,
                    'shipping_provider' => 'TT Virtual UDP',
                    'split_or_combine_tag' => 'combined',
                    'package_id' => $tk1->packages[0]['package_id'],
                    'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
                    'line_items' => [
                        $this->generateOrderItem([
                            'sku_id' => $this->skuMap->third_party_sku_id
                        ]),
                    ]
                ]),
                $this->generateOrder([
                    'id' => $tk2->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_TIKTOK,
                    'status' => TkOriginalOrder::AWAITING_COLLECTION,
                    'shipping_provider' => 'TT Virtual UDP',
                    'split_or_combine_tag' => 'combined',
                    'package_id' => $tk1->packages[0]['package_id'],
                    'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
                    'line_items' => [
                        $this->generateOrderItem([
                            'sku_id' => $this->skuMap->third_party_sku_id
                        ]),
                    ]
                ])
            ]]]), 200)
            ->push(json_encode(['code' => 0,'message' => 'Success', 'data' => [
                "doc_url" => $this->faker->url(),
                "tracking_number"  => $this->faker->randomNumber(9)
            ]]), 200)
            ->whenEmpty(Http::response());

        $this->assertEquals(0, OutboundOrder::where('order_type', OutboundOrder::TYPE_CUSTOMER_LABEL)->count());
        $job = new DispatchOrders();
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_DISTRIBUTED, $tk1->refresh()->state, var_export($tk1->toArray(), true));
        // $this->assertEquals(TkOriginalOrder::STATE_DISTRIBUTED, $tk2->refresh()->state);
        $this->assertEquals(1, OutboundOrder::where('order_type', OutboundOrder::TYPE_CUSTOMER_LABEL)->count()); // 创建三方上传单
        Queue::assertPushedOn('tiktok:bulk-order-confirm-status', BulkOrderConfirmStatus::class);
    }
}
