<?php

namespace Tests\Feature\Home;

use App\BackendTask;
use App\Commodity;
use App\Helper;
use App\Jobs\BackendTaskProcessJob;
use App\Models\WarehouseShippingChannel;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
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
        $order = factory(OutboundOrder::class)->create([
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
        $order = factory(OutboundOrder::class)->create([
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
        $order = factory(OutboundOrder::class)->create([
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
        $order = factory(OutboundOrder::class)->create([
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
        $order = OutboundOrder::find($order->id);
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
     * 测试批量上传文件接口 - 非 label 上传部分
     * @group OutboundOrders
     */
    public function testBatchUploadFiles()
    {
        // 测试空文件数组
        $response = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.batch-upload-files'),
            ['files' => []]
        );
        $response->assertStatus(422);

        // 测试超过50个文件限制
        $files = [];
        for ($i = 0; $i < 51; $i++) {
            $files[] = "O{$this->user->id}2024010000{$i}-packing-slip.pdf";
        }
        $response = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.batch-upload-files'),
            ['files' => $files]
        );
        $response->assertStatus(422);

        // 创建测试订单 - 草稿状态
        $draftOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => OutboundOrder::STATE_DRAFT,
            'orderId' => 'O' . $this->user->id . '2024010000001'
        ]);

        // 创建测试订单 - 非草稿状态
        $finishedOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'orderId' => 'O' . $this->user->id . '2024010000002'
        ]);
        $finishedOrder->state = OutboundOrder::STATE_FINISHED;
        $finishedOrder->save();

        $testFiles = [
            // 有效的订单级别文件 - 草稿状态
            $draftOrder->orderId . '-packing-slip.pdf',
            $draftOrder->orderId . '-packing-list.pdf',
            $draftOrder->orderId . '-invoice.pdf',
            $draftOrder->orderId . '-other.pdf',

            // 非草稿状态订单 - 应该失败
            $finishedOrder->orderId . '-packing-slip.pdf',

            // 不存在的订单ID
            'O' . $this->user->id . '2024010099999-packing-slip.pdf',

            // 无效的文件名格式
            'invalid-filename.txt',
            // 空文件名
            ''
        ];

        $response = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.batch-upload-files'),
            ['files' => $testFiles]
        );

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证成功的文件 - 应该有4个成功（4个订单级别文件）
        $this->assertCount(4, $data['succeeds']);

        // 验证失败的文件 - 应该有4个失败
        $this->assertCount(4, $data['fails']);

        // 验证成功项包含必要字段
        foreach ($data['succeeds'] as $success) {
            $this->assertArrayHasKey('filename', $success);
            $this->assertArrayHasKey('orderId', $success);
            $this->assertArrayHasKey('trackingNo', $success);
            $this->assertArrayHasKey('fileType', $success);
            $this->assertArrayHasKey('id', $success);
            // 验证orderId正确
            $this->assertEquals($draftOrder->orderId, $success['orderId']);
        }

        // 验证失败项包含必要字段
        foreach ($data['fails'] as $fail) {
            $this->assertArrayHasKey('filename', $fail);
            $this->assertArrayHasKey('orderId', $fail);
            $this->assertArrayHasKey('trackingNo', $fail);
            $this->assertArrayHasKey('error', $fail);
        }

        // 验证草稿订单的文件字段已更新
        $draftOrder->refresh();
        $this->assertStringContainsString($draftOrder->orderId . '-packing-slip.pdf', $draftOrder->packing_slip_url);
        $this->assertStringContainsString($draftOrder->orderId . '-packing-list.pdf', $draftOrder->packing_list_url);
        $this->assertStringContainsString($draftOrder->orderId . '-invoice.pdf', $draftOrder->invoice_url);
        $this->assertStringContainsString($draftOrder->orderId . '-other.pdf', $draftOrder->other_url);

        // 验证具体的失败原因
        $failReasons = array_column($data['fails'], 'error');
        // 检查是否包含相关的错误消息（由于draft-state-required包含订单ID参数，使用部分匹配）
        $hasDraftStateError = false;
        $hasInvalidDataError = false;
        $hasInvalidFormatError = false;

        foreach ($failReasons as $reason) {
            if (str_contains($reason, '订单只有在草稿状态时才能上传文件')) {
                $hasDraftStateError = true;
            }
            if (str_contains($reason, '文件数据格式错误')) {
                $hasInvalidDataError = true;
            }
            if (str_contains($reason, '文件名格式不正确')) {
                $hasInvalidFormatError = true;
            }
        }

        $this->assertTrue($hasDraftStateError, 'Should contain draft state error');
        $this->assertTrue($hasInvalidDataError, 'Should contain invalid data error');
        $this->assertTrue($hasInvalidFormatError, 'Should contain invalid format error');
    }

    /**
     * 测试批量上传文件 - label_image_url 更新测试
     * 包括三方上传订单和批量中转订单的 label 文件上传
     * @group OutboundOrders
     */
    public function testBatchUploadFilesLabelImage()
    {
        // 创建三方上传订单（草稿状态）
        $customerLabelOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => OutboundOrder::STATE_DRAFT,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'orderId' => 'O' . $this->user->id . '2024010000010',
            'tracking_no' => 'CL12345678'
        ]);

        // 创建批量中转订单（草稿状态）
        $transferOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => OutboundOrder::STATE_DRAFT,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'orderId' => 'O' . $this->user->id . '2024010000011'
        ]);

        // 为批量中转订单创建一个box
        $transferBox = factory(\App\OutboundOrderDeliveryBox::class)->create([
            'order_id' => $transferOrder->id,
            'tracking_no' => 'TR87654321'
        ]);

        // 测试文件：使用tracking_no作为文件名
        $testFiles = [
            // 三方上传订单的 label 文件
            'CL12345678.png',
            'CL12345678.jpg',

            // 批量中转订单的 box label 文件
            'TR87654321.png',

            // 不存在的tracking_no - 应该失败
            'NOTEXIST123.png',
        ];

        $response = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.batch-upload-files'),
            ['files' => $testFiles]
        );

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证成功的文件 - 应该有3个成功
        $this->assertCount(3, $data['succeeds']);

        // 验证失败的文件 - 应该有1个失败
        $this->assertCount(1, $data['fails']);

        // 验证成功项的具体内容
        $successFilenames = array_column($data['succeeds'], 'filename');
        $this->assertContains('CL12345678.png', $successFilenames);
        $this->assertContains('CL12345678.jpg', $successFilenames);
        $this->assertContains('TR87654321.png', $successFilenames);

        // 验证成功项包含必要字段和正确的值
        foreach ($data['succeeds'] as $success) {
            $this->assertArrayHasKey('filename', $success);
            $this->assertArrayHasKey('orderId', $success);
            $this->assertArrayHasKey('trackingNo', $success);
            $this->assertArrayHasKey('fileType', $success);
            $this->assertEquals('label_image', $success['fileType']);

            // 根据不同的文件验证正确的tracking_no和orderId
            if (str_starts_with($success['filename'], 'CL12345678')) {
                $this->assertEquals('CL12345678', $success['trackingNo']);
                $this->assertEquals($customerLabelOrder->orderId, $success['orderId']);
                $this->assertEquals($customerLabelOrder->id, $success['id']);
                $this->assertArrayNotHasKey('boxId', $success);
            } elseif (str_starts_with($success['filename'], 'TR87654321')) {
                $this->assertEquals('TR87654321', $success['trackingNo']);
                $this->assertEquals($transferOrder->orderId, $success['orderId']);
                $this->assertEquals($transferOrder->id, $success['id']);
                $this->assertArrayHasKey('boxId', $success);
                $this->assertEquals($transferBox->id, $success['boxId']);
            }
        }

        // 验证失败项
        $this->assertEquals('NOTEXIST123.png', $data['fails'][0]['filename']);
        $this->assertEquals('NOTEXIST123', $data['fails'][0]['trackingNo']);
        $this->assertNull($data['fails'][0]['orderId']);

        // 验证三方上传订单的 label_image_url 已更新
        $customerLabelOrder->refresh();
        // 由于文件被转换为OSS URL，检查是否包含文件名（不带扩展名）
        $this->assertStringContainsString('CL12345678', $customerLabelOrder->label_image_url);

        // 验证批量中转订单的 box label_image_url 已更新
        $transferBox->refresh();
        $this->assertStringContainsString('TR87654321', $transferBox->label_image_url);
    }

    /**
     * 测试批量上传文件 - label_image 非草稿状态失败
     * @group OutboundOrders
     */
    public function testBatchUploadFilesLabelImageNonDraftState()
    {
        // 创建非草稿状态的三方上传订单
        $finishedCustomerLabelOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'orderId' => 'O' . $this->user->id . '2024010000020',
            'tracking_no' => 'CL99999999'
        ]);
        $finishedCustomerLabelOrder->state = OutboundOrder::STATE_FINISHED;
        $finishedCustomerLabelOrder->save();

        // 创建非草稿状态的批量中转订单和box
        $finishedTransferOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'orderId' => 'O' . $this->user->id . '2024010000021'
        ]);
        $finishedTransferOrder->state = OutboundOrder::STATE_FINISHED;
        $finishedTransferOrder->save();

        $finishedTransferBox = factory(\App\OutboundOrderDeliveryBox::class)->create([
            'order_id' => $finishedTransferOrder->id,
            'tracking_no' => 'TR99999999'
        ]);

        $testFiles = [
            'CL99999999.png',  // 非草稿状态的三方上传订单
            'TR99999999.png',  // 非草稿状态的批量中转订单
        ];

        $response = $this->signIn($this->user)->patchJson(
            route('home.outbound-orders.batch-upload-files'),
            ['files' => $testFiles]
        );

        $response->assertStatus(200);
        $data = $response->json('data');

        // 应该没有成功的文件
        $this->assertCount(0, $data['succeeds']);

        // 应该有2个失败的文件
        $this->assertCount(2, $data['fails']);

        // 验证失败原因都是非草稿状态
        foreach ($data['fails'] as $fail) {
            // 由于错误消息包含具体的订单ID，我们检查是否包含基础消息
            $this->assertStringContainsString('订单只有在草稿状态时才能上传文件', $fail['error']);
            $this->assertArrayHasKey('trackingNo', $fail);
            $this->assertArrayHasKey('orderId', $fail);
        }
    }


        /**
     * @return void
     * @group testExportSubBoxes
     * @group task-export
     */
    public function testExportSubBoxes()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/outbound-orders/483836312877666304/export-sub-boxes
             * method = POST
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNTc1NTc5LCJleHAiOjE2ODA2NjE5NzksIm5iZiI6MTY4MDU3NTU3OSwianRpIjoiamo3WDA4R3M1eTNSemE0SCIsInN1YiI6IjgyMTI0IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.O8f2wTMV2r9xn2IR8vFGMN4MIJ1pv8OqehD2-VwdeUU","language":"zh_CN"}]
             */
            $response = $this->signIn($this->user)
                ->json('POST', 'home/outbound-orders/' . $bulkOutboundOrder->id . '/export-sub-boxes', $body);
            $response->assertStatus(200);
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);
            $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
            $this->assertTrue($res);
        }
    }

    /**
     * 测试确认分箱，库存不足失败
     * @return void
     */
    public function testChangeStateConfirmSubBoxFail()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX;
        $bulkOutboundOrder->save();

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);

        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        // 模拟几个业务类型的下架方案
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'source_id' => 123456789012345,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
        ]);

        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'source_id' => 543210987654321,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
        ]);

        $response = $this->signIn($this->user)->json('PATCH', 'home/outbound-orders/' . $bulkOutboundOrder->id . '/change-state', [
            'event' => 'confirm-sub-box'
        ]);
        $response->assertExactJson([
            'message' => '订单 item BarCode ： ' . $commodity->barcode . ' 锁定库存失败，需要数量 1 ， 锁定状态 无货 ， 库存详情：总库存 0 ， 可用库存 0 ， 锁定数量 0 ， 其他业务锁定情况：commodity_discard: 123456789012345，锁定数量：1;outbound: 543210987654321，锁定数量：1;',
            'code' => 400,
            'data' => [],
            'meta' => []
        ]);

        app()->setLocale('en_US');

        $response = $this->signIn($this->user)->json('PATCH', 'home/outbound-orders/' . $bulkOutboundOrder->id . '/change-state', [
            'event' => 'confirm-sub-box'
        ]);

        $response->assertStatus(400);

        $response->assertExactJson([
            'message' => 'Order item BarCode: ' . $commodity->barcode . ' failed to lock the inventory, required quantity 1 , lock status Insufficient inventory , Inventory Details: Total 0 ， Avaliable Count 0 ， Locked Count 0 ， other business lock situation: commodity_discard: 123456789012345, Locked Quantity: 1;outbound: 543210987654321, Locked Quantity: 1;',
            'code' => 400,
            'data' => [],
            'meta' => []
        ]);
    }

        /**
     * @return void
     */
    public function testDestroy()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/483254007972892672
             * method = DELETE
             * body = [[]]
             */
            $response = $this->signIn($this->user)->json('DELETE', 'home/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }


    /**
     * 显性校验 lackLabelOrders 单元测试
     * @group outbound-validation
     */
    public function testLackLabelOrdersRequestValidation()
    {
        $this->signIn($this->user);
        // 最小长度为 1 位
        $response = $this->json('GET', 'home/outbound-orders/lack-label-orders', [
            'onlyCount' => 1,
            'warehouseId' => 0,
        ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'warehouse id 的最小长度为 1 位',
            ]);

        // `warehouseId` 为 string
        $response = $this->json('GET', 'home/outbound-orders/lack-label-orders', [
            'onlyCount' => 1,
            'warehouseId' => "asdasdasd",  // 传递空值
        ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'warehouse id 必须是个整数',
            ]);
    }


    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680307481658',
                    'perPage' => '20',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680307481658',
                    'perPage' => '20',
                    'page' => '1',
                    'search-equals-state' => 'waiting_for_ship',
                ),
            2 =>
                array(
                    'g' => '1680314466918',
                    'perPage' => '20',
                    'page' => '1',
                    'queryDateRange' => '2023-03-01 - 2023-04-01',
                    'warehouseId' => '11',
                ),
            3 =>
                array(
                    'g' => '1680314581620',
                    'perPage' => '20',
                    'page' => '1',
                    'queryDateRange' => null,
                    'warehouseId' => '430209440315215872',
                    'search-multiEquals-orderId' => 'B828372303310121',
                ),
            4 =>
                array(
                    'g' => '1680439623708',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483254007972892672',
                    'type' => 'bill_to_third',
                ),
            5 =>
                array(
                    'g' => '1680442621478',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483266584740237312',
                    'type' => 'vc',
                ),
            6 =>
                array(
                    'g' => '1680443469110',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483270094399606784',
                    'type' => 'customer_label',
                ),
            7 =>
                array(
                    'g' => '1680436765373',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483241974288224256',
                    'type' => 'transfer',
                ),
            8 =>
                array(
                    'g' => '1680512283238',
                    'perPage' => '20',
                    'page' => '1',
                    'search-equals-type' => 'customer_label',
                    'search-equals-state' => 'draft',
                    'multiSkuOrBarCode' => 'tetfsdfs',
                    'id' => '483558770790764544',
                    'type' => 'customer_label',
                ),
            9 =>
                array(
                    'g' => '1681263796574',
                    'perPage' => '20',
                    'page' => '1',
                    'search-relates-deliveries|reference_1,reference_2' => null,
                    'search-multiEquals-orderId' => null,
                    'queryDateRange' => null,
                    'warehouseId' => '2',
                    'search-relatesMultiEquals-boxes|tracking_no' => '1Z585F520334189599',
                ),
            10 =>
                array(
                    'g' => '1681449013517',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => 'on_shelves',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders
             * method = GET
             * body = [{"g":"1680307481658","perPage":"20","page":"1"},{"g":"1680307481658","perPage":"20","page":"1","search-equals-state":"waiting_for_ship"},{"g":"1680314466918","perPage":"20","page":"1","queryDateRange":"2023-03-01 - 2023-04-01","warehouseId":"11"},{"g":"1680314581620","perPage":"20","page":"1","queryDateRange":null,"warehouseId":"430209440315215872","search-multiEquals-orderId":"B828372303310121"},{"g":"1680439623708","perPage":"20","page":"1","id":"483254007972892672","type":"bill_to_third"},{"g":"1680442621478","perPage":"20","page":"1","id":"483266584740237312","type":"vc"},{"g":"1680443469110","perPage":"20","page":"1","id":"483270094399606784","type":"customer_label"},{"g":"1680436765373","perPage":"20","page":"1","id":"483241974288224256","type":"transfer"},{"g":"1680512283238","perPage":"20","page":"1","search-equals-type":"customer_label","search-equals-state":"draft","id":"483558770790764544","type":"customer_label"},{"g":"1681263796574","perPage":"20","page":"1","search-relates-deliveries|reference_1,reference_2":null,"search-multiEquals-orderId":null,"queryDateRange":null,"warehouseId":"2","search-relatesMultiEquals-boxes|tracking_no":"1Z585F520334189599"},{"g":"1681449013517","perPage":"50","page":"1","state":"on_shelves"}]
             */
            $response = $this->signIn($this->user)->json('GET', 'home/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * @group zpc-test-00001
     */
    public function testStore()
    {
        $bodyList = [];
        $bulkCommodity = factory(Commodity::class)->create([
            'state' => 'enabled',
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'items' =>
                array(
                    0 =>
                        array(
                            'id' => $bulkCommodity->id,
                            'count' => 1,
                        ),
                ),
            'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/04/8c7d1ef3-f5c3-427e-8eb5-a95b174bd097',
            'tracking_no' => '396485269264',
            'orderType' => 'customer_label',
        );
        $bulkCommodity = factory(Commodity::class)->create([
            'state' => 'enabled',
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'items' =>
                array(
                    0 =>
                        array(
                            'id' => $bulkCommodity->id,
                            'count' => 1,
                        ),
                ),
            'label_image_url' => null,
            'tracking_no' => null,
            'ship_from' => null,
            'reference_1' => null,
            'reference_2' => null,
            'shipping_channel_key' => 'UPS_GRD',
            'ship_to' =>
                array(
                    'contact_name' => 'Roberta Jacksonaskew',
                    'street1' => '10339 S.union',
                    'city' => 'CHICAGO',
                    'state' => 'IL',
                    'postal_code' => '60628',
                    'country' => 'US',
                ),
            'billThirdParty' =>
                array(
                    'bill_third_party_account' => '23A79F',
                    'bill_third_party_postal_code' => '30339',
                ),
            'orderType' => 'bill_to_third',
        );
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'orderType' => 'transfer',
            'isTransport' => false,
            'formData' =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                        ),
                    'sub_box_type' => false,
                ),
            'commodities' =>
                array(
                    0 =>
                        array(
                            'count' => 1,
                            'id' => $bulkCommodity->id,
                            'newBarcode' => $bulkCommodity->barCode,
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->signIn($this->user)->json('POST', 'home/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $this->mockUserPanel([
            'user_id' => 80000,
            'balance' => 0,
            'credit' => 0,
        ]);
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => OutboundOrder::SOURCE_VC,
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'mergeMeta' => 'true',
                ),
            1 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/482469986204520448
             * method = GET
             * body = [{"mergeMeta":"true"},[]]
             */
            $response = $this->signIn($this->user)->json('GET', 'home/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'state' => 'enabled',
            'user_id' => 80000,
        ]);
        $bulkOutboundOrder = factory(OutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $requestIds[] = $bulkOutboundOrder->id;

        $bodyList[] = array(
            'items' =>
                array(
                    0 =>
                        array(
                            'id' => $bulkCommodity->id,
                            'count' => 1,
                        ),
                ),
            'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/04/6cb04e9d-f5ab-438a-8ae8-a0f286adc4c6',
            'tracking_no' => '1ZB3F6230306884946',
            'type' => 'customer_label',
        );
        $bulkOutboundOrder = factory(OutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'order_type' => OutboundOrder::TYPE_TRANSFER]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $requestIds[] = $bulkOutboundOrder->id;
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'order_type' => 'transfer',
            'isTransport' => false,
            'boxes' =>
                array(),
            'formData' =>
                array(
                    'consigneeAddress' =>
                        array(
                            'company_name' => '沃尔玛仓库-KY1',
                            'street1' => '120 Velocity Way.',
                            'street2' => null,
                            'country' => 'US',
                            'state' => 'KY',
                            'city' => 'Shepherdsville',
                            'postal_code' => '40165',
                        ),
                    'warehouse_code' => 'KY1',
                    'third_part_order_id' => '1733705GDM',
                    'sub_box_type' => 1,
                ),
            'commodities' =>
                array(
                    0 =>
                        array(
                            'count' => 37,
                            'id' => $bulkCommodity->id,
                            'newBarcode' => $bulkCommodity->barCode,
                        ),
                ),
        );

        $bulkOutboundOrder = factory(OutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $requestIds[] = $bulkOutboundOrder->id;
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'items' =>
                array(
                    0 =>
                        array(
                            'id' => $bulkCommodity->id,
                            'count' => 1,
                        ),
                ),
            'label_image_url' => null,
            'tracking_no' => null,
            'ship_from' =>
                array(
                    'phone' => null,
                    'contact_name' => null,
                ),
            'reference_1' => '1843373',
            'reference_2' => '20230407_82793_BILL_TO_THIRD_7',
            'shipping_channel_key' => 'UPS_GRD',
            'billThirdParty' =>
                array(
                    'bill_third_party_account' => 'R863V3',
                    'bill_third_party_postal_code' => '29180',
                ),
            'ship_to' =>
                array(
                    'contact_name' => 'Verol Simon',
                    'phone' => '(214) 668-8076',
                    'email' => null,
                    'street1' => '3128 Crest Ridge Dr',
                    'street2' => null,
                    'country' => 'US',
                    'state' => 'TX',
                    'city' => 'Dallas',
                    'postal_code' => '75228',
                ),
            'type' => 'bill_to_third',
        );

        foreach ($bodyList as $k => $body) {
            /**
             * url = /bulk-service/outbound-orders/483440881253355520
             * method = PATCH
             * body = [{"boxes":[{"_id":"483440881521790976","items":[{"id":"442256538619482112","count":1}],"label_image_url":"https:\/\/cdn-assets.iannil.net\/label-of-pdfs\/2023\/04\/6cb04e9d-f5ab-438a-8ae8-a0f286adc4c6","tracking_no":"1ZB3F6230306884946"}],"type":"customer_label"},{"type":"transfer","isTransport":false,"deliveries":[{"_id":"483893794547306496","commodities":[{"count":37,"id":"483890226226401280","newBarcode":"00658738998115"},{"count":40,"id":"483890753790152704","newBarcode":"00658738998139"},{"count":29,"id":"483890396817133568","newBarcode":"00658738998122"},{"count":19,"id":"483890929082699776","newBarcode":"00658738998146"}],"boxes":[],"formData":{"consigneeAddress":{"company_name":"\u6c83\u5c14\u739b\u4ed3\u5e93-KY1","street1":"120 Velocity Way.","street2":null,"country":"US","state":"KY","city":"Shepherdsville","postal_code":"40165"},"warehouse_code":"KY1","third_part_order_id":"1733705GDM","sub_box_type":1}}]},{"deliveries":[{"boxes":[{"_id":"484911874228490240","items":[{"id":"413145250064896000","count":1}],"label_image_url":null,"tracking_no":null}],"formData":{"ship_from":{"phone":null,"contact_name":null},"reference_1":"1843373","reference_2":"20230407_82793_BILL_TO_THIRD_7","shipping_channel_key":"UPS_GRD","billThirdParty":{"bill_third_party_account":"R863V3","bill_third_party_postal_code":"29180"},"ship_to":{"contact_name":"Verol Simon","phone":"(214) 668-8076","email":null,"street1":"3128 Crest Ridge Dr","street2":null,"country":"US","state":"TX","city":"Dallas","postal_code":"75228"}}}],"billThirdParty":{"bill_third_party_account":"R863V3","bill_third_party_postal_code":"29180"},"type":"bill_to_third"}]
             */
            $outboundOrderId = 0;
            if (isset($requestIds[$k])) {
                $outboundOrderId = $requestIds[$k];
            }
            $response = $this->signIn($this->user)->json('PATCH', 'home/outbound-orders/' . $outboundOrderId, $body);
            $response->assertStatus(200);
        }
    }


        /**
     * @return void
     * @group outbound-validation
     */
    public function testLackLabelOrders()
    {
        $bodyList = array(
            0 =>
                array(
                    'onlyCount' => '1',
                ),
            1 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/lack-label-orders
             * method = GET
             * body = [{"onlyCount":"1"},{"perPage":"50","page":"1"}]
             */
            $response = $this->signIn($this->user)->json('GET', 'home/outbound-orders/lack-label-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 测试异步导入中的订单（表字段为导入中），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testGetListAsyncImporting()
    {
        // 保证 redis 缓存是干净的
        Redis::del(OutboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY);
        // 创建一个出库单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse,
            'user_id' => $this->user->id,
        ]);
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 设置出库单的导入状态为导入中
        $outboundOrder->import_status = ExcelReader::$importStatusIng;
        $outboundOrder->save();

        // 查询入库单应该是不存在该条记录的
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);
    }

    /**
     * 测试异步导入中的订单（RedisKEY List 存在这个出库单 ID），测试我查询出库单列表
     * 预期：查不到这条记录被过滤了
     *
     * @group async-import-ing
     */
    public function testGetListAsyncImportingRedis()
    {
        // 创建一个出库单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse,
            'user_id' => $this->user->id,
        ]);
        // 这个时候查询是应该有这一条记录的
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);

        // 加上导入中 缓存的 ids 集合
        $redis = Redis::connection();
        $redis->lpush($outboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, $outboundOrder->id);

        // 获取列表应该不存在该条记录的
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 0,
                ],
            ]);

        // 移除缓存 应该是 1
        $redis->lrem($outboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY, 0, $outboundOrder->id);

        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'query1' => $outboundOrder->orderId,
            ])
        );

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'total' => 1,
                ],
            ]);
    }
}

// @codingStandardsIgnoreEnd
