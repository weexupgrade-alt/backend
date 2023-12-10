<?php

namespace Tests\Feature\Bulk;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\OrderAddress;
use App\PackingMaterial;
use App\User;
use App\Warehouse;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;
    private $warehouse = null;
    private $bulkCommodity = null;
    private $customLabelFormData = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->warehouse = factory(Warehouse::class)->create();
        $packingMaterialSmall = new PackingMaterial([
            'name'      => '小箱子',
            'charge'    => 5,
            'length'    => 8,
            'width'     => 6,
            'height'    => 5,
            'weight'    => 20,
        ]);
        $packingMaterialSmall->save();

        $packingMaterialMiddle = new PackingMaterial([
            'name'      => '中等箱子',
            'charge'    => 7,
            'length'    => 9,
            'width'     => 8,
            'height'    => 6,
            'weight'    => 25,
        ]);
        $packingMaterialMiddle->save();

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;

        $this->bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id'   => $user->id,
            'width'     => $this->faker->numberBetween(1, 10),
            'height'    => $this->faker->numberBetween(1, 10),
            'length'    => $this->faker->numberBetween(1, 10),
            'weight'    => $this->faker->numberBetween(1, 10),
        ]);

        $this->customLabelFormData = [
            'boxes' => [
                [
                    '_id' => 'gbFKtv',
                    'items' => [
                        [
                            'id' => $this->bulkCommodity->id,
                            'count' => $this->faker->numberBetween(1, 100)
                        ]
                    ],
                    'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/11/label-of-pdfs-7295-B800002311150002.pdf',
                    'tracking_no' => $this->faker->word()
                ]
            ],
            'deliveries' => [
                'reference_1' => $this->faker->word()
            ],
            'type' => 'customer_label',
            'warehouseId' => $this->warehouse->id,
            'refNo' => $this->faker->word()
        ];
    }

    /**
     * 大宗出库单创建 - customer_label - 成功
      * @test
 * @group feature/bulk
     */
    public function testCreateCustomerLabelBulkOutboundOrdersSuccess()
    {
        $this->signIn($this->user)->postJson(route('bulk.outbound-orders.store'), $this->customLabelFormData)->assertStatus(200);
    }


    /**
     * 大宗出库单创建 - customer_label - tracking_no 重复
     * @test
     * @group feature/bulk
     */
    public function testCreateCustomerLabelBulkOutboundOrdersTrackingNoExist()
    {
        $formData = $this->customLabelFormData;
        $formData['boxes'][0]['tracking_no'] = '1234567890';

        $this->signIn($this->user)->postJson(route('bulk.outbound-orders.store'), $formData);
        $response = $this->signIn($this->user)->postJson(route('bulk.outbound-orders.store'), $formData);

        $response->assertStatus(422);
        $response->assertJsonFragment(
            [
                'message' => 'Box1 Tracking重复'
            ]
        );
    }

    /**
     * 大宗出库单-确认-成功
     * @test
     * @group feature/bulk
     */
    public function testConfirmBulkOutboundOrdersSuccess()
    {
        $formData = [
                'type' => 'transfer',
                'isTransport' => false,
                'deliveries' => [
                    [
                        '_id' => '6hDflq',
                        'commodities' => [
                            [
                                'count' => $this->faker->numberBetween(1, 100),
                                'id' => $this->bulkCommodity->id
                            ]
                        ],
                        'boxes' => [],
                        'formData' => [
                            'consigneeAddress' => [
                                'company_name' => '123213',
                                'street1' => '123123',
                                'street2' => '123123',
                                'state' => '123123',
                                'city' => '123123',
                                'postal_code' => '1231'
                            ],
                            'sub_box_type' => false,
                            'warehouse_code' => '123123',
                            'third_part_order_id' => $this->faker->numberBetween(1, 10000),
                            'reference_1' => $this->faker->word()
                        ]
                    ]
                ],
                "warehouseId"  => $this->warehouse->id
        ];
        $this->signIn($this->user)->postJson(route('bulk.outbound-orders.store'), $formData);
        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();

        $this->signIn($this->user)->patchJson(
            route('bulk.outbound-orders.change-state', ['id' => $order->id]),
            [
                'event' => 'confirm'
            ]
        )->assertStatus(200);
    }


    /**
     * 大宗出库单更新 - customer_label - 成功
     * @test
     * @group feature/bulk
     */
    public function testCustomerLabelBulkOutboundOrdersUpdateSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'type'      => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id'   => $this->user->id
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        $this->signIn($this->user)->patchJson(
            route('bulk.outbound-orders.update', ['outbound_order' => $order->id]),
            [
                'boxes' => [
                    [
                        '_id' => 'gbFKtv',
                        'items' => [
                            [
                                'id' => $this->bulkCommodity->id,
                                'count' => $this->faker->numberBetween(1, 100)
                            ]
                        ],
                        'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/11/label-of-pdfs-7295-B800002311150002.pdf',
                        'tracking_no' => $this->faker->word()
                    ]
                ],
                'deliveries' => [
                    'reference_1' => $this->faker->word()
                ],
                'warehouseId' => $this->warehouse->id,
                'refNo' => $this->faker->word()
            ]
        )->assertStatus(200);
    }

    /**
     * 大宗出库查看列表 - barCode sku orderId tracking_no 筛选 - 成功
     * @group feature/bulk/OutboundOrders
     */
    public function testBulkOutboundOrdersListBarcodeSkuFilterSuccess()
    {
        $res = $this->signIn($this->user)->get(
            route(
                'bulk.outbound-orders.index',
                [
                    'multiSkuOrBarCode' => 'tetfsdfs,3243243',
                    'multiOrderIdOrTrackingNo' => 'abcd,efg',
                ]
            )
        )->assertStatus(200);
    }
}
