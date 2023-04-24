<?php

namespace Tests\Feature\Bulk;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\OrderAddress;
use App\Warehouse;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Log;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 大宗出库单更新 - customer_label - 成功
     * @group BulkOutboundOrders
     */
    public function testCustomerLabelBulkOutboundOrdersUpdateSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create(['type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $warehouse = factory(Warehouse::class)->create();
        $user = $order->user;
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();
        $bulkCommodity = factory(BulkCommodity::class)->create(['user_id' => $user->id]);
        factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        $this->signIn($user)->patchJson(
            route('bulk.outbound-orders.update', ['outbound_order' => $order->id]),
            [
                'boxes' => [
                    [
                        '_id' => 'gbFKtv',
                        'items' => [
                            [
                                'id' => $bulkCommodity->id,
                                'count' => $this->faker->numberBetween(1, 100)
                            ]
                        ],
                        'label_image_url' => $this->faker->word(),
                        'tracking_no' => $this->faker->word()
                    ]
                ],
                'deliveries' => [
                    'reference_1' => $this->faker->word()
                ],
                'warehouseId' => $warehouse->id,
                'refNo' => $this->faker->word()
            ]
        )->assertStatus(200);

        $order = BulkOutboundOrder::query()->find($order->id);
    }
}
