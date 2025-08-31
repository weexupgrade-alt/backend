<?php

namespace Tests\Api\V2;

use App\Commodity;
use App\Helper;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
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

    public function prepareData()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'erp_name' => User::ERP_MABANG,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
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
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $order->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        return $order;
    }

    /**
     * 测试作废TEMU订单失败
     * @group Temu
     */
    public function testDeleteTemuOrderBlocked()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD',
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_TRANSFER,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
            ]),
        ]);
        $batchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $outboundOrder->user_id]);
        $batchOrderList->bulk_outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->delete(route('api.v2.bulk-outboundOrders.destroy', ['orderId' => $outboundOrder->orderId]))
            ->assertStatus(422) // 该订单目前状态已无法删除，请联系至美通。
            ->assertSee('\u8be5\u8ba2\u5355\u76ee\u524d\u72b6\u6001\u5df2\u65e0\u6cd5\u5220\u9664\uff0c\u8bf7\u8054\u7cfb\u81f3\u7f8e\u901a\u3002');
    }
}
