<?php

namespace Tests\Feature\Home;

use App\BackendTask;
use App\Commodity;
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
use phpmock\phpunit\PHPMock;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use PHPMock;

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
            $mock->shouldReceive('getLabelInfoForMd5')->once()->andReturn();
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
        $pdfContent = "JVBERi0xLjQKJeLjz9MKMyAwIG9iago8PC9GaWx0ZXIvRmxhdGVEZWNvZGUvTGVuZ3RoIDg1Pj5zdHJlYW0KeJwr5HIK4TI1UDA2N1AISeFyDeEK5CpUMFQwAEIImZyroB+RZqjgkq8QCFKs72aoYKkQksYFU2RqYKFnbqJgqhCSy6VhqJCfpmCkGZIFMgoAiIYTWQplbmRzdHJlYW0KZW5kb2JqCjUgMCBvYmoKPDwvQ29udGVudHMgMyAwIFIvVHlwZS9QYWdlL1Jlc291cmNlczw8L0ZvbnQ8PC9GMSAyIDAgUj4+L1hPYmplY3Q8PC9YZjEgMSAwIFI+Pj4+L1BhcmVudCA0IDAgUi9NZWRpYUJveFswIDAgMjk4IDQyMF0+PgplbmRvYmoKNyAwIG9iago8PC9GaWx0ZXIvRmxhdGVEZWNvZGUvTGVuZ3RoIDg1Pj5zdHJlYW0KeJwr5HIK4TI1UDA2N1AISeFyDeEK5CpUMFQwAEIImZyroB+RZqTgkq8QCFKs72aoYKkQksYFU2RqYKFnbqJgqhCSy6VhpJCfpmCkGZIFMgoAiMgTWwplbmRzdHJlYW0KZW5kb2JqCjggMCBvYmoKPDwvQ29udGVudHMgNyAwIFIvVHlwZS9QYWdlL1Jlc291cmNlczw8L0ZvbnQ8PC9GMSAyIDAgUj4+L1hPYmplY3Q8PC9YZjIgNiAwIFI+Pj4+L1BhcmVudCA0IDAgUi9NZWRpYUJveFswIDAgMjk4IDQyMF0+PgplbmRvYmoKMiAwIG9iago8PC9TdWJ0eXBlL1R5cGUxL1R5cGUvRm9udC9CYXNlRm9udC9IZWx2ZXRpY2EvRW5jb2RpbmcvV2luQW5zaUVuY29kaW5nPj4KZW5kb2JqCjEgMCBvYmoKPDwvU3VidHlwZS9Gb3JtL0ZpbHRlci9GbGF0ZURlY29kZS9UeXBlL1hPYmplY3QvTWF0cml4WzEgMCAwIDEgMCAwXS9Gb3JtVHlwZSAxL1Jlc291cmNlczw8L0NvbG9yU3BhY2U8PC9DU3BnL0RldmljZUdyYXkvUENTcCA5IDAgUi9DU3AvRGV2aWNlUkdCPj4vRXh0R1N0YXRlPDwvR1NhIDEwIDAgUj4+L0ZvbnQ8PD4+L1BhdHRlcm48PD4+L1hPYmplY3Q8PC9JbTYgMTEgMCBSPj4+Pi9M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akYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAARvri07z7I0OfGQ99RgoAgJG8qn0KT+oXmvHQZ6QAABjJq9qn8KR+oRkPfUYKAICRvKp9Ck/qF5rx0GekAAAYyavap/CkfqEZD31GCgCAkbyqfQpP6hea8dBnpAAAGMmr2qfwpH6hGQ99RgoAgJG8qn0KT+oXmvHQZ6QAABjJq9qn8KR+oRkPfUYKAICRvKp9Ck/qF5rx0GekAAAYyavap/CkfqEZD31GCgCAkbyqfQpP6hea8dBnpAAAGMmr2qfwpH6hGQ99RgoAgJE+5VXt64UnV6712MY4Z8ZDn5ECAGCk61e1V7PSkqoOy48orLx3Q6GDNsPyiWY89BkpAABGun5V2x9zlkaezdPfWHm14M4R8Zh8uhkPfUYKAICRrl/V9secxOCzc/S7KudqLnW+lJEZZjz0GSkAAEa6flXbH3M2Z59PqZwum+j8diVjzHjoM1IAAIx0/aq2P+bkxp+Pq7xTNtL2Hy/Vv9KMhz4jBQDASNevavtjTmICCm75lMpBL5/QtyNuVzLGjIc+IwUAwEjXr2q5yeV6+22d+PqHV767njWHyvJkMx76jBQAACNdv6qVjDlHZ6tPXJxzqCxPNuOhz0gBADDS9atayZjzY5FXpVZPfELlRPGEQ2V5shkPfUYKAICResac+GyVOPGZlXMXFWmmtixPNuOhz0gBADDS9ata1ZgTn5gSJ35i5YRzlXmsGQ99RgoAgJGuX9WqJp0f6zx/ajtXOeFcZR5rxkOfkQIAYKTrV7WqSefHOt9LBZclmjxXOb5s07nKPNaMhz4jBQDASNevalWTTnAcCy5L7DpX+dWy6wXX5143k9jLh5rx0GekAAAY6fpVLTFDBYvEB6vbEyO7zlV+tew6eLCBH0+Jb+HTzXjoM1IAAIx0/aq2OcK8qvCqTm5oiuw6V/k6Y0TgFv9zSnA9A8x46DNSAACMdP2qtjO/vNp+USc3MUV2nat8GzMicJdeqn+jGQ99RgoAgJGuX9X2J52lCWhp8dKuc5Wrbum6kz9eqn+lGQ99RgoAgJGuX9VKJp347LO6Pr7rXOXCWwo2c72MSWY89BkpAABGun5Vq5p0glNPYktw17nK17e0dKXBZq6XMcmMhz4jBQDASNevahfDS0K8mdygdLHrXOVE8Vfrr/sJ9swkMx76jBQAACNdv6pdTC5LVptZ2h7Zda5yTqJy4el8ihkPfUYKAICRrl/VXo0tq1abWdoe2XWuck6icuHpfIoZD31GCgCAka5f1ZpnqNzeyK5zldNWK9eezkeY8dBnpAAAGOn6Va1whgq+DVad2Fk5Z7V4eQM834yHPiMFAMBI169quYHox13Bt8FzU9u5yjmrt1TeAM8346HPSAEAMNL1q1p6IFoddnZODG45VzlntXh5AzzfjIc+IwUAwEjXr2rpgejHjYdGsOCWnmbiVouXN8DzzXjoM1IAAIx0/aq2MxD9uDc3gl3siq/vrHydMdHMHy/Vv9KMhz4jBQDASNevaqszS2T7bYWlLW9fXJjxelewMpPMeOgzUgAAjHT9qpaYdG63xwef2y2rxU9ULgwY3HWxhmFmPPQZKQAARrp+VVudWYIVSsal51QOlr1eed35Hy/Vv9KMhz4jBQDASNevaomxJVLhts713HQt3U+68k7NROfXy5hkxkOfkQIAYKTrV7XE2BIsclvqxEh1rnKu5lLnSxmZYcZDn5ECAGCk61e13OQSrHNd6sRIdbRyomyufjAmA8x46DNSAACMdP2qlh5eInVuq5WPVKcrL5VdrZ9Lykeb8dBnpAAAGOn6VW1zProtFSlYOFI1VI7UzBXfDMsnmvHQZ6QAABjpU17VCsfAnspVY+D3gvu98SlmPPQZKQAARvKq9ik8qV9oxkOfkQIAYCSvap/Ck/qFZjz0GSkAAEbyqvYpPKlfaMZDn5ECAGAkr2qfwpP6hWY89BkpAABG8qr2KTypX2jGQ5+RAgBgJK9qn8KT+oVmPPQZKQAARvKq9ik8qV9oxkOfkQIAYCSvap/Ck/qFZjz0GSkAAEbyqvYpPKlfaMZDn5ECAGAkr2qfwpP6hWY89BkpAABG8qr2KTypX2jGQ5+RAgBgJK9qn8KT+oVmPPQZKQAARvKq9ik8qV9oxkOfkQIAYKQvPsS7Pym8wYynPyMFAABApxmT1IwUAAAAnWZMUjNSAAAAdJoxSc1IAQAA0GnGJDUjBQAAQKcZk9SMFAAAAJ1mTFIzUgAAAHSaMUnNSAEAANBpxiQ1IwUAAECnGZPUjBQAAACdZkxSM1IAAAB0mjFJzUgBAADQacYkNSMFAABApxmT1IwUAAAAnWZMUjNSAAAAdJoxSc1IAQAA0GnGJDUjBQAAQKcZk9SMFAAAAJ1mTFIzUgAAAHSaMUnNSAEAANBpxiQ1IwUAAECnGZPUjBQAAACdZkxSM1IAAAB0mjFJzUgBAADQacYkNSMFAABApxmT1IwUAAAAnWZMUjNSAAAAdJoxSc1IAQAA0GnGJDUjBQAAQKcZk9SMFAAAAJ1mTFIzUgAAAHSaMUnNSAEAANBpxiQ1IwUAAECnGZPUjBQAAACdZkxSM1LwFl8vLO3NHZfrMH7WRZGlghd7r2022bB3p/Nzd1KbJd3JagOJJhO7EmfdtlF4aQDwcWZ8zc1IQbP9N8Cdd9T4rs030sKYqzZbPbr3XddyIsuhflYbSDTZs+u2YMl1AcCHmvE1NyMFbapeAhMfvNV3y5030tWYr4on6qy2uhl2aWNVisyNpAbV9CVUBQw2kOjw6MaLxeV3BQCfa8bX3IwU9Ai+40WWJT54O++0q8clYt72cFT69Tu+8b1PPyL9xHOLO5/7frSqCzn07ADgE834WpyRggarb5XXixMfvJ132vQr9Obitn9fudf++Ma3P/2I/Se+etDtdQULLnWYi5Z7fEu/AoDfZsbX4owUNFh6n7zdkvjg7bzQVr0Mr65v+/e1+dp/u+vtTz9+XKLhRD/X9WsDlkRb+my0RQOAjzbja3FGCk5begX9Z+N1wUM9fF+5szet7d/X3wflkkZGgDc+/chZnU/8+k5qA1ZFiz/HtmgA8NFmfC3OSMFp5Z+T8jfw25VHp4OGUvGDghf1z7LOEeBcwc4n3nNjtdFWPxtLvwKA32bG1+KMFBwVfIfM1TzRxqtlq9v387b9+/r7oNw7/+2lvffp5wpufmAiW37cVRiwNtrXf60eGj8XAH6DGV+LM1Jw1EMmgngbm6/Qf8KvzfE66Qq5gyLnBrc85OnnCm5+YCJbftxVGLA8WuSB9kQDgE8342txRgqOeshEEGwj8iobOffrhXjD183U+ueg24a/L3i1/iFPP1dt/zNzvf72eoMFE43tRNvpv/zDAACfa8bX4owUHHXiQ/K1J93tUpadNnZiRnq7zbV6D6/W73QV7/ZctchZS/1EHlZVwEPRbiNEfrVkJTQAfIwZ33QzUnDUiQ9J7q3ytpPbNYks6WbSMeO9XeRavYdX63e6uu12/1riC8r7uagZOfRWbbSl4pFflVwUAHy0Gd90M1Jw1IkPSe6t8raTSKs7cVZbqk23GupVwf3FmwqvJdLe7ZrCfuJd3aqNdvGr778N7iq5KwD4XDO+6Wak4KgT73WJgrdtBPusyhJ56W379/XjQa9Ozy0+8fSXXNeJHFfSz1LAyOLblnYOCt7eV+zDEDkRAH6PGV+LM1Jw1OrL8FLNwjZu3uN/Uhjkx4Jt/75+POjHxl51exuhMEVVwaonHulnqef9gD3RXlW42LUfDQDGmPG1OCMFR92+c+7ULGyj6hU6neV7wbZ/X/EGVlt9yNO/rrP5xCP9LN3DfsC2aD9WuNi1Hw0AxpjxtTgjBactvQx/33hRsKqHxPtz1Sf/olrbv694A4lW09d1W3Cp2kVXm0882E/8HjYDdkb7scL+XQHAbzDja3FGCk6LvwkHd9VWWy1Y29jFrrZ/X8GbyV3gE57+UsNLzSyVCq7cDNgc7eu/rneVPDsAmGHG12JDiq9vrDmx5rTE6RdbEkEi1RK9FZYqiZkT+fDEl1389iHXUvjEl/oJnrsT8C3R/jm05K4AYLwZX4sNKb6+sebEmtOWGognyjUQ/9VqtdV7Lo+Zs//hCf72XU//4oj9LUulIkfvBHxXtO+fk0PPDgDGmPG12JBi6R3DmvSaBsE2ltbkTt+vdrErftvxB7fUWELDE3nv0y+pUPX5ORrwXdG+P98fd+0/OwAYY8bXYkOKpXcMa9Jrenzv5NptndzRkZ+nCyZivjo6UWczS6SNRIVcnFy3t/Zv6evFR6iqgfRFvTfaRWPpaOlEAPB8M77jGlLk3jGsWV3T6Xs/qx0mgrwqnr6T1TtPhF0qEqx5fdC5BUuhNrs9tP1Vh4mC12EjV/RjhbdHu32Oq9GuqwHAR5vxHdeQIvJWYM3+mn7fu4r3lgjy4xGbdxLZ+ypm5MSLvbdqg+wvCEYr6TZ47s72/X4uOll70v9/+xOi3T7N1WiboQDgyWZ8xzWkyL0nVL1v5OqcU3VjucoAAECJGe/hDSlys0zVTJSrc07VjeUqAwAAJWa8hzekyM0yVTNRrs45VTeWqwwAAJSY8R7ekCI3y1TNRLk651TdWK4yAABQYsZ7eEOK3CxTNRPl6pxTdWO5ygAAQIkZ7+ENKXKzTNVMlKtzTtWN5SoDAAAlZryHN6TIzTJVE1DurKrKuVy5ygAAQJsZ7+oNKXLzTtWUlDurqnIuV64yAADQZsa7ekOK3LxTNSXlzqqqnMuVqwwAALSZ8a7ekCI371RNSbmzqirncuUqAwAAbWa8qzekyM07VVNS7qyqyrlcucoAAECbGe/qDSly807VlJQ7q6pyLleuMgAA0GbGu3pDis5559xZVZXP1cnlAgAAEma8hzekqJqA3ntWVeVzdXK5AACAhBnv4Q0pqiag955VVflcnVwuAAAgYcZ7eEOKqgnovWdVVT5XJ5cLAABImPEe3pCiagJ671lVlc/VyeXat9lDYvt+9sJ7S9RZOn3nc1Le20Uz1/ZLxSPc1l8tVXIJJUV+bH6/wrmCS+fub3zXVSxFA2CSGd8FDSk6v0/PnVVV+VydXK5Nmz2sbn/gvSXqBE+/DrtUoaq3YEuRJqvqpCvH7+RE57kiP7ZdVedQweChm1sechVL3QIwwIyvgIYUue/o3Jdv1Rf0ubNylatyldvsamn7/rWcuMlEndvTI0kjKcp7SzTWUKr83uJXlD4oV+THhgtLnSgYOXFn/dOuYrVnAD7ajL//DSnS39GJb96qb+dzZ+UqV+WqtdnV0vaLlZEi524yUWe12/01Vb1VXdpqqeAjq7q3ws6PFkmUKv/YrN75UsFIAz/uXVq8eRVfP1ntHIAPNeMvf0OKH78uS0TOquq56qxc5apchTa7Wt1+vea2yD+/LbzJzeyrv82VKu8tXvD2oJLGIgvSi1/tXd1YXiRXKn6TVQXjNXeeS/yU+HFLBb/+K9o0AJ9sxp/9hhRfx0TOquq56qxc5apchf7uJNHV0vZI8OvT/9lbeJM72a+f/n4Db+8tctC7ektnKbmESTd5WzCyIH305vZDH6qSJwvA8834s9+Q4uuYyFlVPVedlatclavKP22sdrW6vTx14U0m6gSf/mZjejuk5KBhNxn5B3W7Zv9OPuUqABhjxt/8hhRfx0TOquq56qxc5apcJb73kLuB4PYTqQtrJuoEn/5mY/N6u97V9k+j5KB5NxnZFTl0506ecBUlQQD4FDP+5jek+Pqmak1V5SqdKTpzvWrm4ieF208ELLy3RJ34s35sb5uNHe3t9L+FklM+4iarCkaWvetWT3zgez6HADzBjL/5DSm+vqlaU1W5SmeKzlw/dnL7w6rt33+7n73w3hJ1bk+verLlvRV+2J58b8E23l4kXar8Kcev/ceVVbfxhKu4rQnAJDP+4Dek+Pqmak1V5SqdKTpzfW8j+POS7X//tuoGCu/t0OklT7m8t6pLS5QKXkLJvQU7eXuRXKnbazn0aF7VL3xMb7+KYFkAxpjxB78hxbdXM/NgQYrOXN/bCP68ZPtt0sQlFN5bok7w9P0nflthtX5VnT+L9xYpWHhvwfolRR54k+UFr4+oei6rpcqv4sfKSxsB+Dgz/uA3pIi81eTWVFWu0pmiM9c/PSz9an97JObqPRTeW6LO0uk7z/1272rlqjo7vSUueafOoUsoKXLoJssLRo6I710qW3UV6Ta2MwHwaDP+4DekiHz55tZUVa7SmaIz15/wyHZiezDj0j0U3luiTvr01ad/+5m5VlWwsLel60rfW7pa/KCSIuWlDhWMnLK6vafzXHvluQB4rBl/8BtSbH4jv+X0yK5cnXNJj7ru/zbdzvbg7S1dcuETSdQpOX3p41fVW+HH+Hv/F/aPuzj3aOevTnnyTZYXvD0lXeR057kOT0QD4Jlm/MFvSHH0peLQ6ZFduTrnkp5z2/z1gtPbd1buP5FEnROn/1itvLfCj3Gk1Ll/Ndf3Ftxb0sBOkXippePaHk35833LVVzsOvHRBeBRZvzBb0jxFfC00yO7cnXOJT3ntvPIDeS2ByukV+4/kUSd2s/DRbXy3k60nW6mqoHV4iUtPfkm2x5N+cN9y1VU7QLgE834m9+Q4ivgaadHduXqnEt6zs5t5Pb+fVHx24tfcrzmiVKFp19XS5xy3duJtnf6KWlgtXJJP0++ybZHU/5k33UVueIADDDjb35Diq+Ap50e2ZWrcy7pOTu3kdv7z0VFbm/pkpcWl5e6WJ/r6tWuRLXrOFWXtlRq6ekf6mF/14kiq6WCK8sLHtq+U7D8Kr5vKcwFwGPN+JvfkOIr4GmnR3bl6pxLes7ObeT2/nNRkdtbuuSlxfFqS4t/XJ9o7GJLImOwvXjB24M2W4qv2d/yz8alXSeKrJYKRi4vuH9QecHyq1gqC8AYM/7sN6T4+ia3K1fnnEiH51I86jaqstwueLVm9R5q7y1e7faRrT7TYLVgkBMFbw/a7+pP9b0F965uLC+SKBUJXl6w5KDygo+6CgA+1Iy//A0pvr7J7crVOSfS4bkUj7qNqiyRNd9XJu6h/N5ue4g/r/TKiwW5ICUFbw8qaexP6b3Vdn6uSK5U/CarCt5uXNpVWLDkKr5/8AoTAfBwM/7yN6TIfVf++CX7qO/cSIfnUjzqNqqyBJetXua7nkj6iNWGXxVMJLqumWjsVbXV3m7D5tqL30y686pWX5272s9t/PKCtxuXdhUWjF9F+ukAMNuMv/8NKXLfmM//5k28KhSmeNRtVGWJr1y6yZ4nEjyosFQ8eC7CZlfXTZb3lugwfvRm55t9Nt9kecHbXfEt5QWDV5F7NACMN+MroCFF7kvz+V++q68KtSkedRtVWVbXBzf2PJHb42qrRQomjr6uv3qTF9Vy1xKPv3NvwcolRR54k6cfzeZB5QUjV7H0RAD4PWZ8FzSkyH17Pv9bOPiqcCjF024DAAB+lRnv4Q0pzk1A7522OvsBAAAeZcYbfkOKczPaufkrUqezHwAA4FFmvOE3pDg3o52bvyJ1OvsBAAAeZcYbfkOKczPaufkrUqezHwAA4FFmvOE3pDg3o52bvyJ1OvsBAAAeZcYbfkOKczPaufkrUqezHwAA4FFmvOE3pMhNSc+fyHKVz2XfzQMAAITNeA9vSJGb0XJrcmdV5araVbUGAAA4ZMZ7eEOK3IyWW5M7qypX1a6qNQAAwCEz3sMbUuRmtNya3FlVuap2Va0BAAAOmfEe3pAiN6Pl1uTOqspVtatqDQAAcMiM9/CGFLkZLbcmd1ZVrqpdVWsAAIBDZryHN6R4/txUNVt9r9N5OgAA0GbG23tDity80znrVU1kP81/facDAABtZry9N6TIzTuds17VRPbT/Nd3OgAA0GbG23tDity80znrVU1kP81/facDAABtZry9N6TIzTuds17VRPbT/Nd3er94xvjekgtMdxVvOLeruclDx52+iqVS6YPWMsfqp2t+r5xrZrOBH2vuXOO5mz+9q2r7RbXEDW9uL0+6cxzADDP+ADakyH1lRHZ1rsn13Hl6p0jS6yDBCrkLTHcVbzi362iHbce1XUWk1P5B6eD7BZdyRVpKH31RMxe2/JYS2zcP3e85UnPpoja3xxvbDJK5GoDPNONPX0OKwu+skrMipz/tC67zDvc7iXS1WueiYEmR1dSHrivdYdtxzVdxW6rkoBPNB68lnivSVeLQSNnVmCeuaHXv5on7DcfLxm9pc3u8sf0UyQsC+DQz/u41pOj87oicFTn9ad9unXe41EZ6WWHbkVKbN/b3lqXtucXpm2k47vRVLH14rn+7dMrS+vSaa6vb088iXnZn+49Fcre087DSt5rbXqLqEayuT1xv8FcAU834o9eQ4uLrtfz0yFmR0891mNN5h8EeltZf/LawsaXFS6f/vT533OpBuZtpOK7nKoIfnv2PVuTzsHRLO09wdW/6WcTL7mwvuc8/L/76RdZvHpfbXqLqESwtzl3vRbVM6wCfZsYfvYYUP37dxL99ys+KnH6uw5zOO4z0sL+lsO3CriL1l7YnYu4809PHdV7Fxfrrc8s/D4Wdb3ZyccrOx+a6cm7v9falI/5eHC++2lLV9n2bx+18XG/3Rm6j7aIAnqD5O+KQhhRfAZ1nRU4/12FO5x3eNrC68bpgYW+JLZFd31fu7K3trfm4zqu4aOy65/JLSD+OVW3PYrVy+d50zPKHe3p7+rie7avX23kVAB9hxh/GhhRfAZ1nRU4/12FO5x1eN/DAgolS8Xv7cWX8xFzM9OUcPa75Ki6e0fXjK/88pB/HqraPZbD4Zp39I0oyxm/1xPb0cQ3bV6+3+SoAPsKMP4ydX/0XZ31fE9mVO6uz56p+3utE/4UFc6WCu14t29we2ZK4nKPHNV/FRWPXPZd/HnaeSK6H088iV7xQOubRT/iJ7bmzeravXm/bPQB8kBl/Gzu/+i/O+r4msit3VmfPVf2814n+CwvmSgVDvVoTPDTR285tHz2u+SouGrvu+cTn4eu/lipX9fDjyuDPd3r4+iZd/NUR18tuf1hy3KHtbQetbk9c7/ffln82AD7OjD+ADSkiXxnf1+S+aKq+nqp6rurnvU70X1gwVyoSKvj0C3vbvOpzx73xKlZPPPR5+Hph6ZTNHv5Zlq4Q7OHafv3IsuDP9088tD1xUMP23PX+/dsTnw2ATzTjT19DisiXxfWXS+JrbjNXVc9V/bzXieYLby/XXuSh7J+71Nv+R+XccW+8ivRvIwcFa35f86OlE3M9/Kl4FsEeTuQN7n21LHF0VcP7zzdySs/23PXefgB67grgUWb83ev8prs46/uayK7cWZ09V/XzXieaL7y9XHvxsjvn5mKuZjl9XO1VLEVI9JO7w9xtJC5zs4eSZxHs4cc66bCJG1761f65J7avntKwPX29kUffc10AzzHjj17nN13ka+hC1VmdPVf1814nmi+8vVx7JWVv1xTGXA1VeNzTruJ6QTxXvGYi1NLp8R5KnkVVD/Ej4luCjz54bq7b3Pb0h2GnvdXtO9cbTLQZB+CzzPij15Bi9cvx1a6IcylyHVbVeW/2E6cUFsyVug4VjHy7pvkJnjjuLVcRPOvHZbn7TNzMRYVcndu9Vc9i31LM3OLEb/dP39n+/QOwujHR3ur2netd/fgd/QQCPMSMv3gNKVa/HF/tijiXItdhVZ33Zj9xSmHBXKnrUFX3H+mt+SpWjyu/itz2V6X2A0Zq5uqU9xC/w5IsO60mVv4JPLtErs3byCVdegqbD6vtegsPAhhjxl+8hhSrX46vdkWcS5HrsKrOe7OfOKWwYK7U9a6q+4/0Vni9J47rvIqg67NyB7W1t7Ox6lmUiByx1MlSwUSfuds4fZmbxTuvt/YsgBlm/MXrfG1YOuv7rohzKXIdVtV5e/b0Qa+2FLadKHUdp/ARBHureo7lx/VfRUT5QVX3v1ktmGv/WZS4rp9o4FDAzas4fZObxePb9683cee5UAAfZMZfvIYUF98vS7uWvrkaVPWTS9qcPXfQxa7CtmsbWy1YVarkQsqPe8tV9B9U/kHd3HX6Y7nvtv7mU1iy2erR7fH6p7eXXG/kuNM3BvAoM/7iNaS4/n6J71r95jqtqp9c0v7sibMuthS2XdjV7W9XG4iXKnmUtce96yrip5QcdO7zsBr2YmPts9jfVfsIvtdcstPqUleJ7c/preR6I8cdvTGAp5nxF68hRfpraOl7Kn7We1NUnZ6rs2OpgdvFhUGWSt1GSFzyxZba3uIVSo5741WkT1k9aOkSIjV3HmLk9kqexeauwvtfdSjRue3B4m/Znih4extHrwvggWb80WtI8XVM7qz3pqg6PVdnU7CNpTWFXS11XtvYq12r1TYfce1x772KyBHptuOfhx8XB1cuhfpzmav2WQR7uL7e6z5LHvTF6YktuZaOJtqsXN5YpODFB+D2wwMwz4w/eg0pvo7JnfXeFFWn5+rsq8pbeIf7FX4slb6WH3++WWd1+/5xb7+KxBHffxu0dGJVzXiudNncxp2Mpy/qdtfm6UebT8Q5uj1dsOFmAD7FjL97DSlWv2Hjcme9N0XV6bk6VfaTFt7h5vYfS+1cyGbBYKvXe/ePe8JVrB7x/bcRiUOragZzpcumW0pnXLqlncZ2Or84/WjziThHt+8UPHotAB9kxp++hhSr37BxubPem6Lq9FydWjsZC+8wt+u6pZ3buP3huU6qjnvOVQQbfvXbnc9D5PSqmt8rX/8wUXOzn2Cd4OWnQ93u2jz9aPOJOEe37xcsvxCAjzPjD2BDitVv2LjcWe9NUXV6rg4AAFBixpt5Q4qqKWl/Fjt9Vmfl3OkAAECJGe/hDSneO0l1ntVZOXc6AABQYsZ7eEOK905SnWd1Vs6dDgAAlJjxHt6Q4r2TVOdZnZVzpwMAACVmvIc3pHjvJNV5Vmfl3OkAAECJGe/hDSneO0l1ntVZOXc6AABQYsZ7eEOKqkmqs5+qnt+bFAAAOGTGG35DiqrZqrOfqp7fmxQAADhkxht+Q4qq2aqzn6qe35sUAAA4ZMYbfkOKqtmqs5+qnt+bFAAAOGTGG35DiqrZqrOfqp7fmxQAADhkxht+Q4qq2aqzn6qe35sUAAA4ZMYbfkOK3GyVW1Mll+tp9wMAABwy4z28IcW5eSdSOSeX62n3AwAAHDLjPbwhxbl5J1I5J5frafcDAAAcMuM9vCHFuXknUjknl+tp9wMAABwy4z28IcW5eSdSOSeX62n3AwAAHDLjPbwhxbl5J1I5J5frafcDAAAcMuM9vCHFubmpak1EVa7OXQAAwCEz3swbUlTNMlUz2k/T3r2qXJ27AACAQ2a8mTekqJplqma0n6a9e1W5OncBAACHzHgzb0hRNctUzWg/TXv3qnJ17gIAAA6Z8WbekKJqlqma0X6a9u5V5ercBQAAHDLjzbwhRdUsUzWj/TTt3avK1bkLAAA4ZMabeUOK3PzFqnNPEAAA+MeM9/CGFO+YjX6jc08QAAD4x4z38IYU75iNfqNzTxAAAPjHjPfwhhTvmI1+o3NPEAAA+MeM9/CGFO+YjX6jc08QAAD4x4z38IYU75iNfqNzTxAAAPjHjPfwGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAAgE4zJqkZKQAAADrNmKRmpAAAAOg0Y5KakQIAAKDTjElqRgoAAIBOMyapGSkAAAA6zZikZqQAAADoNGOSmpECAACg04xJakYKAACATjMmqRkpAAAAOs2YpGakAAAA6DRjkpqRAgAAoNOMSWpGCgAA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MiA4ODIgNTUyIDY2MiA3MTYgNzE2IDMzMCAyNzYgMzMwIDU1MiA2MDZdXS9DSURUb0dJRE1hcC9JZGVudGl0eT4+CmVuZG9iagoxNiAwIG9iago8PC9MZW5ndGggNTE4Pj5zdHJlYW0KL0NJREluaXQgL1Byb2NTZXQgZmluZHJlc291cmNlIGJlZ2luCjEyIGRpY3QgYmVnaW4KYmVnaW5jbWFwCi9DSURTeXN0ZW1JbmZvIDw8IC9SZWdpc3RyeSAoQWRvYmUpIC9PcmRlcmluZyAoVUNTKSAvU3VwcGxlbWVudCAwID4+IGRlZgovQ01hcE5hbWUgL0Fkb2JlLUlkZW50aXR5LVVDUyBkZWYKL0NNYXBUeXBlIDIgZGVmCjEgYmVnaW5jb2Rlc3BhY2VyYW5nZQo8MDAwMD4gPEZGRkY+CmVuZGNvZGVzcGFjZXJhbmdlCjIgYmVnaW5iZnJhbmdlCjwwMDAwPiA8MDAwMD4gPDAwMDA+CjwwMDAxPiA8MDAxNj4gWzwwMDUxPiA8MDA3ND4gPDAwNzk+IDwwMDUwPiA8MDA3Mj4gPDAwNkY+IDwwMDY0PiA8MDA3NT4gPDAwNjM+IDwwMDIwPiA8MDA0RT4gPDAwNjE+IDwwMDZEPiA8MDA2NT4gPDAwNTM+IDwwMDRCPiA8MDA1NT4gPDAwNUI+IDwwMDZDPiA8MDA1RD4gPDAwMzE+IDwwMDU0PiBdCmVuZGJmcmFuZ2UKZW5kY21hcApDTWFwTmFtZSBjdXJyZW50ZGljdCAvQ01hcCBkZWZpbmVyZXNvdXJjZSBwb3AKZW5kCmVuZAoKZW5kc3RyZWFtCmVuZG9iagoxNyAwIG9iago8PC9DSURTeXN0ZW1JbmZvPDwvU3VwcGxlbWVudCAwL1JlZ2lzdHJ5KEFkb2JlKS9PcmRlcmluZyhJZGVudGl0eSk+Pi9TdWJ0eXBlL0NJREZvbnRUeXBlMi9CYXNlRm9udC9MaWJlcmF0aW9uU2Fucy9Gb250RGVzY3JpcHRvciAyMSAwIFIvVHlwZS9Gb250L1dbMFszNjIgMjc2IDU1MiAyNzYgMjc2IDMzMCA1NTIgNDk2IDIyMCA1NTIgNDk2IDI3NiA1NTIgNTUyIDI3NiA1NTIgNTUyIDU1MiA1NTIgNTUyIDY2MiA4MjYgNjYyIDY2MiA1NTIgMjIwIDU1MiA2MDYgNDk2IDU1MiAyNzYgNjYyIDgyNiA3MTYgMjc2IDU1MiA1NTIgNTUyIDU1MiA2NjIgNTUyIDcxNiA3MTYgNjYyIDcxNiA3NzIgNjYyIDU1MiA5MzYgNDk2IDYwNiAyNzYgNjYyIDMzMCAyNzYgNzE2IDU1MiA1NTJdXS9DSURUb0dJRE1hcC9JZGVudGl0eT4+CmVuZG9iagoxOCAwIG9iago8PC9MZW5ndGggNzYzPj5zdHJlYW0KL0NJREluaXQgL1Byb2NTZXQgZmluZHJlc291cmNlIGJlZ2luCjEyIGRpY3QgYmVnaW4KYmVnaW5jbWFwCi9DSURTeXN0ZW1JbmZvIDw8IC9SZWdpc3RyeSAoQWRvYmUpIC9PcmRlcmluZyAoVUNTKSAvU3VwcGxlbWVudCAwID4+IGRlZgovQ01hcE5hbWUgL0Fkb2JlLUlkZW50aXR5LVVDUyBkZWYKL0NNYXBUeXBlIDIgZGVmCjEgYmVnaW5jb2Rlc3BhY2VyYW5nZQo8MDAwMD4gPEZGRkY+CmVuZGNvZGVzcGFjZXJhbmdlCjIgYmVnaW5iZnJhbmdlCjwwMDAwPiA8MDAwMD4gPDAwMDA+CjwwMDAxPiA8MDAzOT4gWzwwMDQ5PiA8MDA2RT4gPDAwMjA+IDwwMDc0PiA8MDA3Mj4gPDAwNjE+IDwwMDczPiA8MDA2OT4gPDAwNjI+IDwwMDc5PiA8MDAzQT4gPDAwMzE+IDwwMDMyPiA8MDAyRj4gPDAwMzA+IDwwMDM2PiA8MDAzMz4gPDAwMzU+IDwwMDM5PiA8MDA0MT4gPDAwNEQ+IDwwMDU2PiA8MDA1MD4gPDAwNkY+IDwwMDZDPiA8MDA2NT4gPDAwNTQ+IDwwMDYzPiA8MDA2OD4gPDAwMkM+IDwwMDUzPiA8MDA2RD4gPDAwNzc+IDwwMDY2PiA8MDA3NT4gPDAwNEM+IDwwMDY0PiA8MDA3MD4gPDAwNDI+IDwwMDY3PiA8MDA1NT4gPDAwNTI+IDwwMDRCPiA8MDA0Mz4gPDAwNEY+IDwwMDU4PiA8MDAzND4gPDAwNTc+IDwwMDZCPiA8MDA0Nj4gPDAwNUI+IDwwMDU5PiA8MDAyRD4gPDAwNUQ+IDwwMDQ0PiA8MDAzNz4gPDAwMzg+IF0KZW5kYmZyYW5nZQplbmRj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zCzv25s34PyxSwUz218i27xBfJqvdvDf+bC394p9fHwizfBri+wuFRjexZ+T19YC/DsPxpbhTSzAz07zQpkFw50FqJQ+zkynC3NrqSnSciU/YKoggyWwvv28LYBJlUaTjvk5CI578zg+aimToTj5LYEAd2WmwGgWFud3Z3YuB+YXp4MHZvfMBvP7zc5NBy9vw+1SOAf9/+X2f0o8+n+AiKaUCmVuZHN0cmVhbQplbmRvYmoKNCAwIG9iago8PC9LaWRzWzUgMCBSIDggMCBSXS9UeXBlL1BhZ2VzL0NvdW50IDI+PgplbmRvYmoKMjQgMCBvYmoKPDwvVHlwZS9DYXRhbG9nL1BhZ2VzIDQgMCBSPj4KZW5kb2JqCjI1IDAgb2JqCjw8L01vZERhdGUoRDoyMDIzMTIwMTE3MjYxNCswOCcwMCcpL0NyZWF0aW9uRGF0ZShEOjIwMjMxMjAxMTcyNjE0KzA4JzAwJykvUHJvZHVjZXIoaVRleHSuIDUuNS4zIKkyMDAwLTIwMTQgaVRleHQgR3JvdXAgTlYgXChBR1BMLXZlcnNpb25cKSk+PgplbmRvYmoKeHJlZgowIDI2CjAwMDAwMDAwMDAgNjU1MzUgZiAKMDAwMDAwMDY3MyAwMDAwMCBuIAowMDAwMDAwNTg1IDAwMDAwIG4gCjAwMDAwMDAwMTUgMDAwMDAgbiAKMDAwMDA5MTA4MCAwMDAwMCBuIAowMDAwMDAwMTY2IDAwMDAwIG4gCjAwMDAwMDExMDkgMDAwMDAgbiAKMDAwMDAwMDMwMCAwMDAwMCBuIAowMDAwMDAwNDUxIDAwMDAwIG4gCjAwMDAwMDMwNTEgMDAwMDAgbiAKMDAwMDAwMzA4NyAwMDAwMCBuIAowMDAwMDAzMjA2IDAwMDAwIG4gCjAwMDAwNzMzNjggMDAwMDAgbiAKMDAwMDA3MzUwMyAwMDAwMCBuIAowMDAwMDczNjMzIDAwMDAwIG4gCjAwMDAwNzUzODYgMDAwMDAgbiAKMDAwMDA3NTY3NCAwMDAwMCBuIAowMDAwMDc2MjQxIDAwMDAwIG4gCjAwMDAwNzY2NjQgMDAwMDAgbiAKMDAwMDA3NzQ3NiAwMDAwMCBuIAowMDAwMDc5NjA1IDAwMDAwIG4gCjAwMDAwNzk5MDMgMDAwMDAgbiAKMDAwMDA4MDE5NCAwMDAwMCBuIAowMDAwMDgzNzgwIDAwMDAwIG4gCjAwMDAwOTExMzcgMDAwMDAgbiAKMDAwMDA5MTE4MyAwMDAwMCBuIAp0cmFpbGVyCjw8L0luZm8gMjUgMCBSL0lEIFs8N2IyMTRiODQ0NWQ2OWVkZWQ5M2VjY2Q2NGJhNGQ2M2Q+PDdiMjE0Yjg0NDVkNjllZGVkOTNlY2NkNjRiYTRkNjNkPl0vUm9vdCAyNCAwIFIvU2l6ZSAyNj4+CiVpVGV4dC01LjUuMwpzdGFydHhyZWYKOTEzNDEKJSVFT0YK";

        $curl = $this->getFunctionMock('\App', 'curl_exec');
        $curl->expects($this->any())->willReturn(base64_decode($pdfContent));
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
