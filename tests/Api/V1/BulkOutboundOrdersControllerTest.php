<?php

namespace Tests\Api\V1;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodesTimeout;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOutboundOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->balance = 1000;
        $this->user->save();
        $this->mockUserPanel($this->user->getAttributes());
//        $this->withoutExceptionHandling();
    }

    /**
     * 测试通过V1 接口创建大宗订单时，产品COUNT错误
     * @group BulkOutboundOrders
     */
    public function testCreateOutboundOrdersWithWrongItemsCount()
    {
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            "api/v1/bulk-outbound-orders",
            [
                'erp_name' => User::ERP_JHERP,
                'erp_order_id' => '247573862-C2',
                'warehouse_id' => 1,
                'type' => BulkOutboundOrder::SOURCE_WAYFAIR,
                'boxes' => [
                    [
                        'tracking_no' => '782987105309',
                        'label_image_url' => 'label-of-pdfs/testurl',
                        'items' => [
                            [
                                'id' => $this->faker->randomNumber(),
                                'count' => 1,
                            ],
                            [
                                'id' => $this->faker->randomNumber(),
                                'count' => 'ONE',
                            ]
                        ]
                    ]
                ],
            ]
        )->assertStatus(422)
            ->assertSeeText('\u521b\u5efa\u5931\u8d25: Box1 \u8d27\u7269\u4fe1\u606f\u4e0d\u5b8c\u6574');// 创建失败: Box1 货物信息不完整
    }

    /**
     * 测试通过V1 接口创建大宗订单时，合并相同SKU的产品
     * @group BulkOutboundOrders
     */
    public function testCreateOutboundOrdersMergeSkuItems()
    {
        Queue::fake();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            "api/v1/bulk-outbound-orders",
            [
                'erp_name' => User::ERP_JHERP,
                'erp_order_id' => '247573862-C2',
                'warehouse_id' => 1,
                'type' => BulkOutboundOrder::SOURCE_WAYFAIR,
                'boxes' => [
                    [
                        'tracking_no' => '782987105309',
                        'label_image_url' => 'label-of-pdfs/testurl',
                        'items' => [
                            [
                                'id' => $commodity->id,
                                'count' => 1,
                            ],
                            [
                                'id' => $commodity->id,
                                'count' => 1,
                            ]
                        ]
                    ]
                ],
            ]
        );
        $response->assertStatus(200);
        // 合并后只创建一个 OrderItem
        $query = OrderItem::query()->where([
            'commodity_id' => $commodity->id,
            'orderable_type' => BulkOutboundOrder::class,
        ]);
        $this->assertEquals(1, $query->count());
        // 合并 items 中的 count 数量
        $this->assertEquals(2, $query->first()->count);

        $orderId = $response->json('orderId');
        $order = BulkOutboundOrder::where('orderId', $orderId)->first();

        // 订单会进行锁库存，状态应当会到： STATE_ACCOUNTING_INVENTORY ，然后交由 CheckingOrderInventoryJob 处理
        // 先断言订单状态为 STATE_ACCOUNTING_INVENTORY
        $this->assertEquals(BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY, $order->state);

        // 手动触发一下 CheckingOrderInventoryJob
        $order->runEvent('accounting_inventory');

        // 此时库存是不足的
        $this->assertEquals(false, $order->isStockSufficiency());
        // 未有锁到库存，不会触发打水印任务
        Queue::assertNotPushed(AdminBulkOutboundOrderMarkBarcodes::class);
        Queue::assertNotPushed(AdminBulkOutboundOrderMarkBarcodesTimeout::class);
    }

    public function testStoreWithMaterial()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);
        $data = [
            'erp_name' => User::ERP_JHERP,
            'erp_order_id' => '247573862-C2',
            'warehouse_id' => 1,
            'type' => BulkOutboundOrder::SOURCE_WAYFAIR,
            'boxes' => [
                [
                    'tracking_no' => '782987105309',
                    'label_image_url' => 'label-of-pdfs/testurl',
                    'items' => [
                        [
                            'id' => $commodity->id,
                            'count' => 1,
                        ],
                    ]
                ]
            ],
        ];
        // 传递一个错误的包材选项，应该为 422
        $data['boxes'][0]['package_type'] = 'WRONG';
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            "api/v1/bulk-outbound-orders",
            $data
        )->assertStatus(422);

        // 传递正确的包材选项，应该为 200
        $data['boxes'][0]['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            "api/v1/bulk-outbound-orders",
            $data
        )->assertStatus(200);
        $box = OutboundOrderDeliveryBox::latest('id')->first();
        $this->assertEquals($box->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }

    public function testIndex()
    {
        $this->prepareData();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v1.bulk-outboundOrders.index', [
            'erp_name' => User::ERP_MABANG
        ]));
        $response->assertStatus(200);
        $data = $response->json('0');
        // 断言有关联
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('deliveries', $data);
        $this->assertArrayHasKey('items', $data['deliveries'][0]);
        $this->assertArrayHasKey('commodity', $data['deliveries'][0]['items'][0]);
        $this->assertArrayHasKey('boxes', $data['deliveries'][0]);
        $this->assertArrayHasKey('items', $data['deliveries'][0]['boxes'][0]);
        $this->assertArrayHasKey('commodity', $data['deliveries'][0]['boxes'][0]['items'][0]);
        $this->assertArrayHasKey('packing_material', $data['deliveries'][0]['boxes'][0]);
        $this->assertArrayHasKey('ship_to', $data['deliveries'][0]);
    }

    public function testShow()
    {
        $order = $this->prepareData();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v1.bulk-outboundOrders.show', [
            'queryValue' => $order->orderId,
            'erp_name' => User::ERP_MABANG
        ]));
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('deliveries', $data);
        $this->assertArrayHasKey('items', $data['deliveries'][0]);
        $this->assertArrayHasKey('commodity', $data['deliveries'][0]['items'][0]);
        $this->assertArrayHasKey('boxes', $data['deliveries'][0]);
        $this->assertArrayHasKey('items', $data['deliveries'][0]['boxes'][0]);
        $this->assertArrayHasKey('commodity', $data['deliveries'][0]['boxes'][0]['items'][0]);
        $this->assertArrayHasKey('packing_material', $data['deliveries'][0]['boxes'][0]);
        $this->assertArrayHasKey('ship_to', $data['deliveries'][0]);

        // 同样的，换成用 erp_order_id 查询，应当也能查出
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v2.bulk-outboundOrders.show', [
            'erp_name' => User::ERP_MABANG,
            'queryValue' => $order->erp_order_id,
            'query_type' => 'erp_order_id',
        ]));
        $response->assertSee($order->orderId);
    }

    public function prepareData()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'erp_name' => User::ERP_MABANG,
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
            'commodity_id' => $bulkCommodity->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
        ]);
        return $order;
    }
}
