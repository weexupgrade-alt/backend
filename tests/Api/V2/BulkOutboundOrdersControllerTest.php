<?php

namespace Tests\Api\V2;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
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
        $this->user->save();
        $this->user->balance = 1000;
        $this->mockUserPanel($this->user->getAttributes());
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
            "api/v2/bulk-outbound-orders",
            $data
        )->assertStatus(422);

        // 传递正确的包材选项，应该为 200
        $data['boxes'][0]['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $testResponse = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            "api/v2/bulk-outbound-orders",
            $data
        );
        $testResponse->assertStatus(200);
        $order = BulkOutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
        $this->assertEquals($order->tracking_no, '782987105309');
        $this->assertEquals($order->warehouse_id, 1);
        $this->assertEquals($order->erp_name, User::ERP_JHERP);
        $this->assertEquals($order->erp_order_id, '247573862-C2');
        $this->assertEquals($order->label_image_url, Helper::ossUrl('/label-of-pdfs/testurl'));
    }

    public function testIndex()
    {
        $this->withoutExceptionHandling();
        $this->prepareData();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v2.bulk-outboundOrders.index', [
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
        $this->withoutExceptionHandling();
        $order = $this->prepareData();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(route('api.v2.bulk-outboundOrders.show', [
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
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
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
        factory(OrderItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'orderable_type' => BulkOutboundOrder::class,
            'orderable_id' => $order->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
        ]);
        return $order;
    }
    /**
     * 测试作废TEMU订单失败
     * @group Temu
     */
    public function testDeleteTemuOrderBlocked()
    {
        $outboundOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $batchOrderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->bulk_outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->delete(route('api.v2.bulk-outboundOrders.destroy', ['orderId' => $outboundOrder->orderId]))
            ->assertStatus(422) // 该订单目前状态已无法删除，请联系至美通。
            ->assertSee('\u8be5\u8ba2\u5355\u76ee\u524d\u72b6\u6001\u5df2\u65e0\u6cd5\u5220\u9664\uff0c\u8bf7\u8054\u7cfb\u81f3\u7f8e\u901a\u3002');
    }
}
