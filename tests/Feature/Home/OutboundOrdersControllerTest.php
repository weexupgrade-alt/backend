<?php

namespace Tests\Feature\Home;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => 'FedEx_GRD']);
        $this->app['redis']->flushdb();
    }

    /**
     * 小包出库查看订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersShowSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $states = [
            OutboundOrder::STATE_DRAFT,
            OutboundOrder::STATE_ACCOUNTING_INVENTORY,
            OutboundOrder::STATE_WAITING_FOR_SORT,
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_FINISHED,
        ];
        foreach ($states as $state) {
            $order->changeState($state);
            $response = $this->signIn($order->user)->get(
                route('home.outbound-orders.show', ['outbound_order' => $order->id])
            );
            $response->assertStatus(200)
                ->assertSee($order->id)
                ->assertSee($address->id);
            $data = $response->json('data');
            // 断言有 ship_to 和 items.commodity
            $this->assertArrayHasKey('items', $data);
            // 断言 items 中有 status
            $this->assertArrayHasKey('status', $data['items'][0]);
            $this->assertArrayHasKey('commodity', $data['items'][0]);
            $this->assertArrayHasKey('ship_to', $data);
        }
    }

    /**
     * 小包出库查看列表 - 成功
     * @group remove-like
     */
    public function testOutboundOrdersListSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'shop_name' => 'abc',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $response = $this->signIn($order->user)->get(
            route('home.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items.commodity
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);

        //验证queryShopName能正常搜索
        $response = $this->signIn($order->user)->get(
            route('home.outbound-orders.index', ['queryShopName' => $order->shop_name])
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);
    }

    /**
     * 小包出库查看列表 - 筛选多单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersListIsMultiOrderTrueFilterSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->get(
            route(
                'home.outbound-orders.index',
                [
                    'queryIsMultiOrder' => true
                ]
            )
        )->assertStatus(200);
    }

    /**
     * 小包出库查看列表 - 不筛选多单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersListIsMultiOrderFalseFilterSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->get(
            route(
                'home.outbound-orders.index',
                [
                    'queryIsMultiOrder' => false
                ]
            )
        )->assertStatus(200);
    }

    /**
     * 小包出库查看列表 - 物流状态筛选 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersListTrackingStatusFilterSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->get(
            route(
                'home.outbound-orders.index',
                [
                    'queryTrackingStatus' => '送达'
                ]
            )
        )->assertStatus(200);
    }

    /**
     * 小包创建出库单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersStoreSuccess()
    {
        $user = User::find(80000);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'width' => 1,
            'height' => 1,
            'length' => 1,
            'weight' => 1,
        ]);
        $items = [
            [
                'key' => $commodity->id,
                'count' => $this->faker->numberBetween(1, 100)
            ], [
                'key' => $commodity->id,
                'count' => $this->faker->numberBetween(1, 100)
            ],
        ];
        $this->signIn($user)->postJson(
            route('home.outbound-orders.store'),
            [
                'ref_no' => $this->faker->word(),
                'shop_name' => $this->faker->word(),
                'shipping_channel_key' => 'FedEx_GRD',
                'package_type' => null,
                'is_sigcon' => false,
                'remark' => $this->faker->sentence(),
                'orderType' => 'outbound_order',
                'packing_slip_url' => 'picking-slip-of-xxx.pdf',
                'packing_list_url' => 'packing_list-of-xxx.pdf',
                'invoice_url' => 'invoice-of-xxx.pdf',
                'other_url' => 'other-url-xxx.pdf',
                'consigneeAddress' => [
                    'country' => 'US',
                    'contact_name' => 'TEST NAME',
                    'street1' => '4101 W 42nd Pl, Chicago',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'postal_code' => '60632',
                ],
                'items' => $items,
            ]
        )->assertStatus(200);
         $order = OutboundOrder::latest()->first();
        $this->assertNotNull($order->packing_slip_url);
        $this->assertNotNull($order->packing_list_url);
        $this->assertNotNull($order->invoice_url);
        $this->assertNotNull($order->other_url);

        // 断言 order 的 item_count 等于 items 所有 count 之和
        // @whj-notice item_count 正常更新后，这里再打开
        // $order = OutboundOrder::latest()->first();
        // $this->assertEquals(
        //     array_sum(array_column($items, 'count')),
        //     $order->item_count
        // );
    }

    /**
     * test outbound order store with package type
     */
    public function testOutboundOrdersStoreWithPackageType()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'width' => 1,
            'height' => 1,
            'length' => 1,
            'weight' => 1,
        ]);
        $orderData = [
            'ref_no' => $this->faker->word(),
            'shop_name' => $this->faker->word(),
            'shipping_channel_key' => 'FedEx_GRD',
            'is_sigcon' => false,
            'remark' => $this->faker->sentence(),
            'orderType' => 'outbound_order',
            'consigneeAddress' => [
                'country' => 'US',
                'contact_name' => 'TEST NAME',
                'street1' => '4101 W 42nd Pl, Chicago',
                'city' => 'Chicago',
                'state' => 'IL',
                'postal_code' => '60632',
            ],
            'items' => [
                [
                    'key' => $commodity->id,
                    'count' => 1 ,
                ],
            ],
        ];
        //post wrong package type
        $orderData['package_type'] = 'wrong_package_type';
        $this->signIn($this->user)->postJson(
            route('home.outbound-orders.store'),
            $orderData
        )->assertStatus(422);

        //post with package type is null
        $orderData['package_type'] = null;
        $this->signIn($this->user)->postJson(
            route('home.outbound-orders.store'),
            $orderData
        )->assertStatus(200);
        $order = OutboundOrder::latest()->first();
        $this->assertEquals($order->package_type, null);

        // post right package type
        $orderData['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->signIn($this->user)->postJson(
            route('home.outbound-orders.store'),
            $orderData
        )->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }

    /**
     * 小包更新出库单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersUpdateSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $user = $order->user;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'width' => 1,
            'height' => 1,
            'length' => 1,
            'weight' => 1,
        ]);
        // 绑定仓库对应渠道
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $order->warehouse_id, 'channel_key' => 'FedEx_GRD']);
        $this->signIn($user)->patchJson(
            route('home.outbound-orders.update', ['outbound_order' => $order->id]),
            [
                'ref_no' => $this->faker->word(),
                'shop_name' => $this->faker->word(),
                'shipping_channel_key' => 'FedEx_GRD',
                'package_type' => null,
                'is_sigcon' => false,
                'remark' => $this->faker->sentence(),
                'orderType' => 'outbound_order',
                'packing_slip_url' => 'picking-slip-of-xxx.pdf',
                'packing_list_url' => 'packing_list-of-xxx.pdf',
                'invoice_url' => 'invoice-of-xxx.pdf',
                'other_url' => 'other-url-xxx.pdf',
                'consigneeAddress' => [
                    'country' => 'US',
                    'contact_name' => 'TEST NAME',
                    'street1' => '4101 W 42nd Pl, Chicago',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'postal_code' => '60632',
                ],
                'items' => [
                    [
                        'key' => $commodity->id,
                        'count' => 1,
                    ],
                ],
            ]
        )->assertStatus(200);

        $order->refresh();
        $this->assertNotNull($order->packing_slip_url);
        $this->assertNotNull($order->packing_list_url);
        $this->assertNotNull($order->invoice_url);
        $this->assertNotNull($order->other_url);
    }

    /**
     * 小包更新出库单
     * @group OutboundOrders
     */
    public function testOutboundOrdersUpdateWithPackageType()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $user = $order->user;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'width' => 1,
            'height' => 1,
            'length' => 1,
            'weight' => 1,
        ]);
        // 绑定仓库对应渠道
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $order->warehouse_id, 'channel_key' => 'FedEx_GRD']);
        $orderData = [
            'ref_no' => $this->faker->word(),
            'shop_name' => $this->faker->word(),
            'shipping_channel_key' => 'FedEx_GRD',
            'is_sigcon' => false,
            'remark' => $this->faker->sentence(),
            'orderType' => 'outbound_order',
            'consigneeAddress' => [
                'country' => 'US',
                'contact_name' => 'TEST NAME',
                'street1' => '4101 W 42nd Pl, Chicago',
                'city' => 'Chicago',
                'state' => 'IL',
                'postal_code' => '60632',
            ],
            'items' => [
                [
                    'key' => $commodity->id,
                    'count' => 1,
                ],
            ],
        ];

        // post the wrong package_type
        $orderData['package_type'] = 'wrong_package_type';
        $this->signIn($user)->patchJson(
            route('home.outbound-orders.update', ['outbound_order' => $order->id]),
            $orderData
        )->assertStatus(422);

        //post with package type is null
        $orderData['package_type'] = null;
        $this->signIn($user)->patchJson(
            route('home.outbound-orders.update', ['outbound_order' => $order->id]),
            $orderData
        )->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, null);

        // post right package type
        $orderData['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $this->signIn($user)->patchJson(
            route('home.outbound-orders.update', ['outbound_order' => $order->id]),
            $orderData
        )->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }

    /**
     * 小包出库复制订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersDuplicateSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(200);
    }

    /**
     * 非转运批量中转订单一键重发 - 成功
     * @group OutboundOrders
     */
    public function testTransferOrdersDuplicateSuccess()
    {
        $this->withoutExceptionHandling();
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'is_transport' => false,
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
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(200);
    }

    /**
     * 平台自提直连订单一键重发 - 成功
     * @group OutboundOrders
     */
    public function testBillToThirdOrdersDuplicateSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'is_transport' => false,
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(200);
    }

    /**
     * 转运批量中转订单一键重发 - 失败（不支持）
     * @group OutboundOrders
     */
    public function testTransportTransferOrdersDulicateFailed()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'is_transport' => true,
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
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.duplicate', ['id' => $order->id])
        )->assertStatus(422)->assertSee('\u8be5\u8ba2\u5355\u7c7b\u578b\u4e0d\u652f\u6301\u4e00\u952e\u91cd\u53d1transfer');
    }

    /**
     * 小包出库批量作废订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersBatchDeleteSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000
        ]);
        $testResponse = $this->signIn($order->user)->deleteJson(
            route('home.outbound-orders.spread-batch-delete'),
            [
                'ids' => [$order->id],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]
        );
        $testResponse->assertStatus(200);
    }

    /**
     * 小包出库确认订单 - 成功
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testOutboundOrdersConfirmSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->expectsJobs(BackendTaskProcessJob::class);

        $order = OutboundOrder::find($order->id);
        $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.change-state', ['id' => $order->id]),
            [
                'event' => 'confirm'
            ]
        )->assertStatus(200);
    }

    /**
     * ChangeStateRequest 请求验证 - 成功和失败测试
     * @group outbound-validation
     */
    public function testChangeStateRequestValidation()
    {
        $event = 'confirm';
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        // `id` 不是整数
        $response = $this->signIn($this->user)
            ->patchJson(route('home.outbound-orders.change-state', ['id' => 'invalid-id']), [
            'event' => $event,
        ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 必须是个整数',
            ]);

        // `id` 小于 1
        $response = $this->signIn($this->user)
            ->patchJson(route('home.outbound-orders.change-state', ['id' => 0]), [
            'event' => $event,
        ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 的最小长度为 1 位',
            ]);
        $response = $this->signIn($this->user)
            ->patchJson(route('home.outbound-orders.change-state', ['id' => $order->id]), [
            'event' => '',
        ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'event 字段必须填写',
            ]);

        // `event` 不是字符串
        $response = $this->signIn($this->user)
            ->patchJson(route('home.outbound-orders.change-state', ['id' => $order->id]), [
            'event' => 12345,
        ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'event 必须是字符串',
            ]);
    }

    /**
     * remarkSaveRequest 请求验证 - 成功和失败测试
     * @group outbound-validation
     */
    public function testRemarkSaveRequestValidation()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        // `id` 不是整数
        $response = $this->signIn($this->user)
            ->patchJson(route('home.outbound-orders.remark-save', ['id' => 'invalid-id']), [
                'remark' => 'test remark',
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 必须是个整数',
            ]);

        // `id` 小于 1
        $response = $this->signIn($this->user)
            ->patchJson(route('home.outbound-orders.remark-save', ['id' => 0]), [
                'remark' => 'test remark',
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'id 的最小长度为 1 位',
            ]);

        // 成功添加
        $response = $this->signIn($this->user)
            ->patchJson(route('home.outbound-orders.remark-save', ['id' => $order->id]), [
                'remark' => 'test remark',
            ]);
        $response->assertStatus(200);
        $order = BulkOutboundOrder::find($order->id);
        $this->assertEquals('test remark', $order->remark);
    }

    /**
     * 小包出库确认订单后台执行 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersBackendConfirmSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->once()->andReturn([
                'labelUrl' => $this->faker->word(),
                'trackingNumber' => $this->faker->word(),
            ]);
        });
        $this->setPrivateValue($order, 'api', $shippingChannel);
        $order->runEvent('confirming');
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());
        // 应该也创建了热 key 记录确认开始 一共有 5 分钟
        $key = "outbound_order:{$order->id}:confirm_at";
        if (!Redis::exists($key)) {
            $this->fail("Redis key {$key} does not exist.");
        }
    }

    /**
     * 小包出库确认后核算库存 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersAccountAfterConfirmSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'count' => 1,
            'commodity_id' => $commodity->id
        ]);
        $order->refresh();
        $commodity->refresh();
        // 构造需要核算的仓储货物
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $order->warehouse->id,
            'type' => null,
            'maxcount' => 1000,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $storageBox->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $order->changeState(OutboundOrder::STATE_ACCOUNTING_INVENTORY);
        $order->runEvent('accounting_inventory');
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());
    }

    /**
     * 小包出库确认后核算库存 - 已满足不继续核算
     * @group OutboundOrders
     */
    public function testOutboundOrdersAccountAfterConfirmWithSufficiencySuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_ACCOUNTING_INVENTORY;
        $order->stock_sufficiency = true;
        $order->save();
        $order->runEvent('accounting_inventory');
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->currentState());
    }

    /**
     * 小包出库确认后核算库存 - 库存不足
     * @group OutboundOrders
     */
    public function testOutboundOrdersAccountAfterConfirmFail()
    {
        $order = factory(OutboundOrder::class)->create();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'count' => 1,
            'commodity_id' => $commodity->id
        ]);
        $order->changeState(OutboundOrder::STATE_ACCOUNTING_INVENTORY);
        $order->runEvent('accounting_inventory');
        $this->assertFalse($order->stock_sufficiency);
    }

    /**
     * 小包出库批量取消确认订单 - 成功
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testOutboundOrdersBatchRevertSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.batch-revert'),
            ['ids' => [$order->id]]
        )->assertStatus(200);
    }

    /**
     * 出库单 变更订单状态 - 请求验证
     * @return void
     * @group outbound-validation
    */
    public function testBatchRevertRequestValidation()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        // 非整数类型的 ID
        $response = $this->signIn($order->user)
            ->patchJson(route('home.outbound-orders.batch-revert'), [
                'ids' => ['invalid-string']
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 必须是个整数',
            ]);

        // 小于 1 的 ID
        $response = $this->signIn($order->user)
            ->patchJson(route('home.outbound-orders.batch-revert'), [
                'ids' => [0]
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 的最小长度为 1 位',
            ]);

        // 无效的 Snowflake ID
        $invalidSnowflakeId = 'abc123';
        $response = $this->signIn($order->user)
            ->patchJson(route('home.outbound-orders.batch-revert'), [
                'ids' => [$invalidSnowflakeId]
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 必须是个整数',
            ]);

        // 5. 测试空的 ids
        $response = $this->signIn($order->user)
            ->patchJson(route('home.outbound-orders.batch-revert'), [
                'ids' => []
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids 字段必须填写',
            ]);
    }

    /**
     * 小包出库分批确认订单 - 成功
     * @group OutboundOrders
     * @group OutboundOrdersConfirm
     * @group outbound-validation
     */
    public function testOutboundOrdersSpreadBatchConfirmSuccess()
    {
        $order = factory(OutboundOrder::class)->create(['shipping_channel_key' => 'PAC_SS']);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.spread-batch-confirm'),
            [
                'ids' => [$order->id],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]
        )->assertStatus(200);
    }

    /**
     * 小包出库分批确认订单 - 成功 - 预检
     * @group OutboundOrders
     * @group OutboundOrdersConfirm2
     */
    public function testOutboundOrdersSpreadBatchConfirmWithSufficiencySuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000, 'state' => OutboundOrder::STATE_DRAFT, 'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $res = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.spread-batch-confirm'),
            [
                'preCheck' => true,
                'currentState' => OutboundOrder::STATE_DRAFT
            ]
        );
        $res->assertStatus(200);
        $this->assertEquals($res->json('data')['totalTargetNum'], 1);
        $this->assertEquals($res->json('data')['totalTargetNumError'], 0);
        $this->assertEquals($res->json('data')['specificMsg'], '预检，当前可执行的该类订单数目为1');
        $this->assertEquals($res->json('data')['taskIds'], []);
    }

    /**
     * 小包出库分批确认订单 - 成功
     * @group OutboundOrders
     * @group OutboundOrdersConfirm3
     */
    public function testOutboundOrdersSpreadBatchConfirmWithSufficiencySuccess2()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000, 'state' => OutboundOrder::STATE_DRAFT, 'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS',
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => 80000, 'state' => OutboundOrder::STATE_DRAFT, 'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'shipping_channel_key' => 'PAC_SS',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order2->id
        ]);
        $res = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.spread-batch-confirm'),
            [
                'currentState' => OutboundOrder::STATE_DRAFT,
                'specificIds' => "$order->id,$order2->id",
            ]
        );

        $res->assertStatus(200);
        $this->assertEquals($res->json('data')['totalTargetNum'], 2);
        $this->assertEquals($res->json('data')['totalTargetNumError'], 0);

        $res = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.spread-batch-confirm'),
            [
                'currentState' => OutboundOrder::STATE_DRAFT,
                'specificIds' => "$order->id,$order2->id",
            ]
        );
        $res->assertStatus(422);
        $this->assertEquals($res->json('message'), "没有找到符合条件的订单");

        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000, 'state' => OutboundOrder::STATE_DRAFT, 'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS',
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order2 = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000, 'state' => OutboundOrder::STATE_DRAFT, 'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'shipping_channel_key' => 'PAC_SS',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order2->id
        ]);
        $res = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.spread-batch-confirm'),
            [
                'currentState' => OutboundOrder::STATE_DRAFT,
                'specificIds' => "$order->id,$order2->id",
            ]
        );
        $res->assertStatus(200);
        $this->assertEquals($res->json('data')['totalTargetNum'], 2);
        $this->assertEquals($res->json('data')['totalTargetNumError'], 0);
    }
    /**
     * 当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。'
     * 小包出库分批确认订单
     * @group OutboundOrdersConfirm4
     */
    public function testOutboundOrdersSpreadBatchConfirmWithSufficiency3()
    {
        $class = BTaskOutboundOrdersConfirm::class;
        $class::$maxTargetsNum = 1;

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000, 'state' => OutboundOrder::STATE_DRAFT, 'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS',
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => 80000, 'state' => OutboundOrder::STATE_DRAFT, 'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'shipping_channel_key' => 'PAC_SS',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order2->id
        ]);
        $res = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.spread-batch-confirm'),
            [
                'currentState' => OutboundOrder::STATE_DRAFT,
                'specificIds' => "$order->id,$order2->id",
            ]
        );
        $res->assertStatus(422);
        $this->assertEquals($res->json('message'), "当前可执行的标的数目为2，数目过大，请缩小筛选范围");
        $class::$maxTargetsNum = 1000;
    }

    /**
     * 没有找到符合条件的订单
     * 小包出库分批确认订单
     * @group OutboundOrdersConfirm5
     */
    public function testOutboundOrdersSpreadBatchConfirmWithSufficiency4()
    {
        $res = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.spread-batch-confirm'),
            [
                'currentState' => OutboundOrder::STATE_DRAFT,
                'ids' => [123],
                'preCheck' => false
            ]
        );
        $res->assertStatus(422);
        $this->assertEquals($res->json('message'), "没有找到符合条件的订单");
    }

    /**
     * 小包出库分批确认订单 - 显性校验测试
     * @group outbound-validation
     */
    public function testOutboundOrdersSpreadBatchConfirmRequestValidation()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_DRAFT);

        // `ids` 为非整数类型
        $response = $this->signIn($order->user)
            ->patchJson(route('home.outbound-orders.spread-batch-confirm'), [
                'ids' => ['invalid-string'],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '出库单参数错误',
            ]);

        // `ids` 为小于 1 的值
        $response = $this->signIn($order->user)
            ->patchJson(route('home.outbound-orders.spread-batch-confirm'), [
                'ids' => [0],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '出库单参数错误',
            ]);

        // `ids` 包含无效的 Snowflake ID
        $invalidSnowflakeId = 'abc123';
        $response = $this->signIn($order->user)
            ->patchJson(route('home.outbound-orders.spread-batch-confirm'), [
                'ids' => [$invalidSnowflakeId],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '出库单参数错误',
            ]);
    }

    /**
     * 小包出库分批作废订单 - 成功
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testOutboundOrdersSpreadBatchDeleteSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->deleteJson(
            route('home.outbound-orders.spread-batch-delete'),
            [
                'ids' => [$order->id],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]
        )->assertStatus(200);
    }

    /**
     * 小包出库分批作废订单 - 显性校验测试
     * @group outbound-validation
     */
    public function testOutboundOrdersSpreadBatchDeleteRequestValidation()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_DRAFT);

        // `ids` 为非整数类型
        $response = $this->signIn($order->user)
            ->deleteJson(route('home.outbound-orders.spread-batch-delete'), [
                'ids' => ['invalid-string'],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '出库单参数错误',
            ]);

        // `ids` 为小于 1 的值
        $response = $this->signIn($order->user)
            ->deleteJson(route('home.outbound-orders.spread-batch-delete'), [
                'ids' => [0],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '出库单参数错误',
            ]);

        // `ids` 包含无效的 Snowflake ID
        $invalidSnowflakeId = 'abc123';
        $response = $this->signIn($order->user)
            ->deleteJson(route('home.outbound-orders.spread-batch-delete'), [
                'ids' => [$invalidSnowflakeId],
                'currentState' => OutboundOrder::STATE_DRAFT
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '出库单参数错误',
            ]);
    }

    /**
     * 小包出库查询特定Filter移除时间限制 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersQueryRemoveTimeLimitSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'ref_no' => $this->faker->word()
        ]);
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $startDate = Carbon::parse($order->created_at)->subYear();
        $endDate = $startDate->clone()->addDay();
        $queryDateRange = $startDate->format('Y-m-d') . ' - ' . $endDate->format('Y-m-d');
        $list = [
            'queryContactName' => $address->contact_name,
            'queryRefNo' => $order->ref_no,
            'queryMultiOrderId' => $order->tracking_no,
        ];
        foreach ($list as $key => $value) {
            $this->signIn($order->user)->get(
                route(
                    'home.outbound-orders.stock-out-index',
                    [
                        'queryDateRange' => $queryDateRange,
                        'warehouseId' => $order->warehouse_id,
                        $key => $value
                    ]
                ),
            )->assertStatus(200)
                ->assertSee($order->id);
        }
    }

    /**
     * 小包出库导出特定订单 - 成功
     * @group OutboundOrders
     * @group ExcelExport
     */
    public function testOutboundOrdersExportSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $startDate = Carbon::parse($order->created_at)->subYear();
        $endDate = $startDate->clone()->addDay();
        $queryDateRange = $startDate->format('Y-m-d') . ' - ' . $endDate->format('Y-m-d');
        $response = $this->signIn($order->user)->get(
            route(
                'home.outbound-orders.stock-out-index',
                [
                    'queryDateRange' => $queryDateRange,
                    'exportExcel' => true,
                    'ids' => (string)$order->id,
                ]
            ),
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 小包出库使用仓库未绑定的渠道
     * @group OutboundOrders
     */
    public function testOutboundOrdersWithInvalidShippingChannel()
    {
        $this->signIn($this->user)->postJson(
            route('home.outbound-orders.store'),
            [
                'ref_no' => $this->faker->word(),
                'shop_name' => $this->faker->word(),
                'shipping_channel_key' => 'FedEx_GRD_LARGE',
                'package_type' => null,
                'is_sigcon' => false,
                'remark' => $this->faker->sentence(),
                'orderType' => 'outbound_order',
                'consigneeAddress' => [
                    'country' => 'US',
                    'contact_name' => 'TEST NAME',
                    'street1' => '4101 W 42nd Pl, Chicago',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'postal_code' => '60632',
                ],
                'items' => [],
            ]
        )->assertStatus(422)
            ->assertSee('\u8bf7\u9009\u62e9\u5176\u4ed6\u6e20\u9053'); //请选择其他渠道

        // 更新
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->signIn($order->user)->patchJson(
            route('home.outbound-orders.update', ['outbound_order' => $order->id]),
            [
                'ref_no' => $this->faker->word(),
                'shop_name' => $this->faker->word(),
                'shipping_channel_key' => 'FedEx_GRD_LARGE',
                'package_type' => null,
                'is_sigcon' => false,
                'remark' => $this->faker->sentence(),
                'orderType' => 'outbound_order',
                'consigneeAddress' => [
                    'country' => 'US',
                    'contact_name' => 'TEST NAME',
                    'street1' => '4101 W 42nd Pl, Chicago',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'postal_code' => '60632',
                ],
                'items' => [],
            ]
        )->assertStatus(422)
            ->assertSee('\u8bf7\u9009\u62e9\u5176\u4ed6\u6e20\u9053'); //请选择其他渠道
    }


    /**
     * 测试批量上传箱唛（支持一件代发、三方直连和三方上传三种订单类型）
     */
    public function testBatchPickingSlips()
    {
        // 测试空数据
        $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-picking-slips'), [
            'PackingSlips' => []
        ])->assertStatus(status: 400);

        // 测试超过最大数量限制
        $slips = [];
        for ($i = 0; $i < 51; $i++) {
            $slips[] = [
                'orderId' => $i,
                'packing_slip_url' => 'picking-slip-of-xxx'
            ];
        }

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-picking-slips'), [
            'PackingSlips' => $slips
        ]);
        $message = $response->json('message');
        $this->assertEquals('上传文件数不能超过50', $message);

        // 随机选择订单类型 - 现在支持所有三种类型
        $orderTypes = [
            OutboundOrder::TYPE_OUTBOUND_ORDER,    // 一件代发
            OutboundOrder::TYPE_BILL_TO_THIRD,     // 三方直连
            OutboundOrder::TYPE_CUSTOMER_LABEL     // 三方上传
        ];
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
            'state' => OutboundOrder::STATE_DRAFT
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
        ]);
        $order2->changeState(OutboundOrder::STATE_FINISHED); // 非草稿状态

        $slips = [
            [
                'orderId' => $order1->orderId,
                'packing_slip_url' => 'packing-slips-of-1'
            ],
            [
                'orderId' => $order2->orderId,
                'packing_slip_url' => 'packing-slips-of-2'
            ],
            [
                'orderId' => "999999", // 不存在的订单ID
                'packing_slip_url' => 'packing-slips-of-3'
            ]
        ];

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-picking-slips'), [
            'PackingSlips' => $slips
        ]);
        $response->assertStatus(200);

        $data = $response->json('data');

        // 验证成功的结果
        $this->assertCount(1, $data['succeeds']);
        $this->assertEquals($order1->orderId, $data['succeeds'][0]['orderId']);
        $this->assertEquals(Helper::ossUrl('packing-slips-of-1'), $order1->fresh()->packing_slip_url);

        // 验证失败的结果
        $this->assertCount(2, $data['fails']);
        $this->assertEquals($order2->orderId, $data['fails'][0]['orderId']);
        $this->assertEquals('订单只有在草稿状态时才能上传箱唛', $data['fails'][0]['error']);
        $this->assertEquals(999999, $data['fails'][1]['orderId']);
        $this->assertEquals('无法匹配到您的订单', $data['fails'][1]['error']);
    }

    public function testBatchPackingLists()
    {
        // 测试空数据
        $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-packing-lists'), [
            'PackingLists' => []
        ])->assertStatus(400);

        // 测试超过最大数量限制
        $lists = [];
        for ($i = 0; $i < 51; $i++) {
            $lists[] = [
                'orderId' => $i,
                'packing_list_url' => 'packing-list-' . $i . '.pdf'
            ];
        }

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-packing-lists'), [
            'PackingLists' => $lists
        ]);
        $this->assertEquals(400, $response->getStatusCode());

        // 随机选择订单类型 - 支持所有订单类型
        $orderTypes = [
            OutboundOrder::TYPE_OUTBOUND_ORDER,    // 一件代发
            OutboundOrder::TYPE_BILL_TO_THIRD,     // 三方直连
            OutboundOrder::TYPE_CUSTOMER_LABEL,    // 三方上传
            OutboundOrder::TYPE_TRANSFER           // 批量中转
        ];
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
            'state' => OutboundOrder::STATE_DRAFT
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
        ]);
        $order2->changeState(OutboundOrder::STATE_FINISHED); // 非草稿状态

        $lists = [
            [
                'orderId' => $order1->orderId,
                'packing_list_url' => 'packing-list-of-1.pdf'
            ],
            [
                'orderId' => $order2->orderId,
                'packing_list_url' => 'packing-list-of-2.pdf'
            ],
            [
                'orderId' => "999999", // 不存在的订单ID
                'packing_list_url' => 'packing-list-of-3.pdf'
            ]
        ];

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-packing-lists'), [
            'PackingLists' => $lists
        ]);
        $response->assertStatus(200);

        $data = $response->json('data');

        // 验证成功的结果
        $this->assertCount(1, $data['succeeds']);
        $this->assertEquals($order1->orderId, $data['succeeds'][0]['orderId']);
        $this->assertEquals(Helper::ossUrl('packing-list-of-1.pdf'), $order1->fresh()->packing_list_url);

        // 验证失败的结果
        $this->assertCount(2, $data['fails']);
        $this->assertEquals($order2->orderId, $data['fails'][0]['orderId']);
        $this->assertEquals('订单只有在草稿状态时才能上传文件', $data['fails'][0]['error']);
        $this->assertEquals(999999, $data['fails'][1]['orderId']);
        $this->assertEquals('无法匹配到您的订单', $data['fails'][1]['error']);
    }

    public function testBatchInvoices()
    {
        // 测试空数据
        $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-invoices'), [
            'invoices' => []
        ])->assertStatus(400);

        // 测试超过最大数量限制
        $invoices = [];
        for ($i = 0; $i < 51; $i++) {
            $invoices[] = [
                'orderId' => $i,
                'invoice_url' => 'invoice-' . $i . '.pdf'
            ];
        }

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-invoices'), [
            'invoices' => $invoices
        ]);
        $this->assertEquals(400, $response->getStatusCode());

        // 随机选择订单类型 - 支持所有订单类型
        $orderTypes = [
            OutboundOrder::TYPE_OUTBOUND_ORDER,    // 一件代发
            OutboundOrder::TYPE_BILL_TO_THIRD,     // 三方直连
            OutboundOrder::TYPE_CUSTOMER_LABEL,    // 三方上传
            OutboundOrder::TYPE_TRANSFER           // 批量中转
        ];
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
            'state' => OutboundOrder::STATE_DRAFT
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
        ]);
        $order2->changeState(OutboundOrder::STATE_FINISHED); // 非草稿状态

        $invoices = [
            [
                'orderId' => $order1->orderId,
                'invoice_url' => 'invoice-of-1.pdf'
            ],
            [
                'orderId' => $order2->orderId,
                'invoice_url' => 'invoice-of-2.pdf'
            ],
            [
                'orderId' => "999999", // 不存在的订单ID
                'invoice_url' => 'invoice-of-3.pdf'
            ]
        ];

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-invoices'), [
            'invoices' => $invoices
        ]);
        $response->assertStatus(200);

        $data = $response->json('data');

        // 验证成功的结果
        $this->assertCount(1, $data['succeeds']);
        $this->assertEquals($order1->orderId, $data['succeeds'][0]['orderId']);
        $this->assertEquals(Helper::ossUrl('invoice-of-1.pdf'), $order1->fresh()->invoice_url);

        // 验证失败的结果
        $this->assertCount(2, $data['fails']);
        $this->assertEquals($order2->orderId, $data['fails'][0]['orderId']);
        $this->assertEquals('订单只有在草稿状态时才能上传文件', $data['fails'][0]['error']);
        $this->assertEquals(999999, $data['fails'][1]['orderId']);
        $this->assertEquals('无法匹配到您的订单', $data['fails'][1]['error']);
    }

    public function testBatchOthers()
    {
        // 测试空数据
        $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-others'), [
            'others' => []
        ])->assertStatus(400);

        // 测试超过最大数量限制
        $others = [];
        for ($i = 0; $i < 51; $i++) {
            $others[] = [
                'orderId' => $i,
                'other_url' => 'other-file-' . $i . '.pdf'
            ];
        }

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-others'), [
            'others' => $others
        ]);
        $this->assertEquals(400, $response->getStatusCode());

        // 随机选择订单类型 - 支持所有订单类型
        $orderTypes = [
            OutboundOrder::TYPE_OUTBOUND_ORDER,    // 一件代发
            OutboundOrder::TYPE_BILL_TO_THIRD,     // 三方直连
            OutboundOrder::TYPE_CUSTOMER_LABEL,    // 三方上传
            OutboundOrder::TYPE_TRANSFER           // 批量中转
        ];
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
            'state' => OutboundOrder::STATE_DRAFT
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => $this->faker->randomElement($orderTypes),
        ]);
        $order2->changeState(OutboundOrder::STATE_FINISHED); // 非草稿状态

        $others = [
            [
                'orderId' => $order1->orderId,
                'other_url' => 'other-file-of-1.pdf'
            ],
            [
                'orderId' => $order2->orderId,
                'other_url' => 'other-file-of-2.pdf'
            ],
            [
                'orderId' => "999999", // 不存在的订单ID
                'other_url' => 'other-file-of-3.pdf'
            ]
        ];

        $response = $this->signIn($this->user)->patchJson(route('home.outbound-orders.batch-others'), [
            'others' => $others
        ]);
        $response->assertStatus(200);

        $data = $response->json('data');

        // 验证成功的结果
        $this->assertCount(1, $data['succeeds']);
        $this->assertEquals($order1->orderId, $data['succeeds'][0]['orderId']);
        $this->assertEquals(Helper::ossUrl('other-file-of-1.pdf'), $order1->fresh()->other_url);

        // 验证失败的结果
        $this->assertCount(2, $data['fails']);
        $this->assertEquals($order2->orderId, $data['fails'][0]['orderId']);
        $this->assertEquals('订单只有在草稿状态时才能上传文件', $data['fails'][0]['error']);
        $this->assertEquals(999999, $data['fails'][1]['orderId']);
        $this->assertEquals('无法匹配到您的订单', $data['fails'][1]['error']);
    }
}

// @codingStandardsIgnoreEnd
