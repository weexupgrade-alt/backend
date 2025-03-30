<?php

namespace Tests\Feature\Bulk\Outbound;

use App\BulkOutboundOrder;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderWarehouseStorageBoxMap;
use App\InventoryLog;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodesTimeout;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Log;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

/**
 * 大宗订单出库 单元测试
 */
class BulkOutboundOrderTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->balance = 1000;
        $user->save();

        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    public function testTryLockItems()
    {
        $bulk = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
        ]);
        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'label_image_url' => 'http://www.baidu.com',
        ]);

        $order->stock_sufficiency = true;
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $order->save();

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulk->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $order->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 1,
        ]));

        \Queue::fake();
        $order->tryLockItems();

        \Queue::assertPushedOn('file-service', AdminBulkOutboundOrderMarkBarcodes::class);
        \Queue::assertPushed(AdminBulkOutboundOrderMarkBarcodesTimeout::class, function ($job) use ($order) {
            return $job->ids = $order->id;
        });

        // 应该能正常锁定到库存：
        $this->assertEquals($order->items->first()->lock_status, OrderItem::SKU_SUFFINCIENCY);
        // 应该有生成了下架方案
        $this->assertTrue(WarehouseStorageCommodityBacklog::where('source', WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
            ->where('commodity_id', $bulk->id)
            ->where('warehouse_id', $order->warehouse_id)
            ->where('source_id', $order->id)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->where('count', 1)
            ->exists());

        // 订单的发货区域，已经填充了
        $this->assertEquals($order->sort_area, 'rack');
    }


    /**
     * 完整的 测试大宗三方订单流程
     */
    public function testThirdOrder()
    {
        \Queue::fake();
        $bulk = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);
        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $bulk->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'label_image_url' => 'http://www.baidu.com',
        ]);
        $order->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 1,
        ]));
        $order->confirm();

        // confirm 会触发到 to_lock_and_sort 方法，状态为： STATE_ACCOUNTING_INVENTORY
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY);
        \Queue::assertPushed(CheckingOrderInventoryJob::class);

        // 模拟 CheckingOrderInventoryJob 的执行, 进行库存锁定
        $order->runEvent('accounting_inventory');
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_WAITING_FOR_SORT);

        // 库存充足，生成了下架方案
        $this->assertTrue($order->refresh()->stock_sufficiency);
        $this->assertTrue(WarehouseStorageCommodityBacklog::where('source', WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
            ->where('commodity_id', $bulk->id)
            ->where('warehouse_id', $order->warehouse_id)
            ->where('source_id', $order->id)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->where('count', 1)
            ->exists());

        $order->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SHIP);
        // 出库
        $order->runCharge();
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_FINISHED);
        $this->assertEquals($item->refresh()->mounted_count, 99);
        $this->assertEquals($bulk->commodityWarehouse(1)->total_mounted_count, 99);
        // 断言有出入库日志
        $log = WarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->where('change_method', InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(1, $log->deduce_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(99, $log->after_quantity);
        $this->assertEquals($bulk->user_id, $log->user_id);
    }

    /**
     * 完整的 测试大宗 transfer 转运订单
     */
    public function testTransferOrderSuccess()
    {
        $bulk = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'maxcount' => 1000,
            'is_transport' => true,
        ]);

        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => 'transfer',
            'is_transport' => true,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'custom_channel' => 1,
        ]);

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order,
        ]);

        $order->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 1,
        ]));

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $bulkWarehouseEntryBox = factory(InboundOrderBox::class)->create([
            'order_id' => $order->id
        ]);

        factory(InboundOrderBoxItem::class)->create([
            'count' => 100,
            'created_at' => now(),
            'updated_at' => now(),
            'mounted_count' => 100,
            'real_count' => 100,
            'commodity_id' => $bulk->id,
            'box_id' => $bulkWarehouseEntryBox->id,
        ]);


        factory(InboundOrderWarehouseStorageBoxMap::class)->create([
            'bulk_storage_box_id' => $storageBox->id,
            'bulk_warehouse_entry_box_id' => $bulkWarehouseEntryBox->id,
        ]);

        $order->transport_meta = [
            [
                'boxes' => [
                    [
                        'box_id' => $bulkWarehouseEntryBox->id
                    ]
                ]
            ]
        ];
        $order->save();

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => $storageBox->id,
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $bulk->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        $order->confirm();

        // confirm 转运单确认，状态为： STATE_WAITING_FOR_PACKING_SLIP
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP);

        // confirm_packing_slip
        $order->runEvent('confirm_packing_slip');

        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->meta = [
            'tray_count' => '1'
        ];
        $order->save();

        // 打印拣货单
        $response = $this->adminSignIn()->get(route('admin.outbound-orders.print-pick-list', [
            'id' => $order->id,
        ]));
        $response->assertStatus(200);

        // 出库
        $order->refresh();
        $order->runCharge();
        $bulk->refresh();
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_FINISHED);
        $this->assertEquals($item->refresh()->mounted_count, 99);
        $this->assertEquals($bulk->commodityWarehouse(1)->total_mounted_count, 99);
        // 断言有出入库日志
        $log = WarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->where('change_method', InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(1, $log->deduce_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(99, $log->after_quantity);
        $this->assertEquals($bulk->user_id, $log->user_id);
    }

    /**
     * 完整的 测试大宗 transfer 转运订单 - 单个 boxItem 不满足减扣
     */
    public function testVCTransferOrderNotEnoughSuccess()
    {
        $bulk = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'maxcount' => 1000,
            'is_transport' => true,
        ]);

        $stoargeHistory = factory(WarehouseStorageHistory::class)->create([
            'released_at' => null,
            'user_id' => $this->user->id,
            'container_id' => $container->id,
        ]);

        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => 'transfer',
            'is_transport' => true,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'custom_channel' => 1,
            'packing_slip_url' => 'sfds',
        ]);

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
        ]);

        $order->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 2,
        ]));

        $boxes = [];
        $items = [];
        for ($i = 0; $i < 2; $i++) {
            $storageBox = factory(WarehouseStorageBox::class)->create([
                'container_id' => $container,
                'storage_area' => Warehouse::AREA_RACK,
            ]);

            $bulkWarehouseEntryBox = factory(InboundOrderBox::class)->create([
                'order_id' => $order->id
            ]);

            factory(InboundOrderBoxItem::class)->create([
                'count' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                'mounted_count' => 1,
                'real_count' => 1,
                'commodity_id' => $bulk->id,
                'box_id' => $bulkWarehouseEntryBox->id,
            ]);

            factory(InboundOrderWarehouseStorageBoxMap::class)->create([
                'bulk_storage_box_id' => $storageBox->id,
                'bulk_warehouse_entry_box_id' => $bulkWarehouseEntryBox->id,
            ]);

            $item = factory(WarehouseStorageBoxCommodity::class)->create([
                'commodity_id' => $bulk->id,
                'box_id' => $storageBox->id,
                'mounted_count' => 1,
                'count' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'warehouse_id' => 1,
            ]);

            $boxes[] = [
                'box_id' => $bulkWarehouseEntryBox->id
            ];

            $items[] = [
                'boxItem' => $item,
                'box' => $storageBox,
            ];
        }

        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $bulk->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 2;
        $commodityWarehouse->save();

        $order->transport_meta = [
            [
                'boxes' => $boxes
            ]
        ];
        $order->save();

        $order->confirm();

        // confirm 转运单确认，状态为： STATE_WAITING_FOR_PACKING_SLIP
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP);

        // confirm_packing_slip
        $order->runEvent('confirm_packing_slip');

        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->meta = [
            'tray_count' => '1'
        ];
        $order->save();

        // 出库
        $order->refresh();
        $order->runCharge();

        // 断言
        $bulk->refresh();
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_FINISHED);
        $this->assertEquals($bulk->commodityWarehouse(1)->total_mounted_count, 0);

        foreach ($items as $item) {
            // 断言 boxItem 是否扣完
            $this->assertEquals($item['boxItem']->refresh()->mounted_count, 0);

            // 断言 box 是否释放
            $this->assertNotNull($item['box']->refresh()->deleted_at);
        }

        // 断言有出入库日志
        $logs = WarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->where('change_method', InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER)
            ->orderBy('id', 'desc')
            ->get();
        $this->assertEquals(2, $logs->count());

        foreach ($logs as $key => $log) {
            $this->assertEquals(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, $log->event);
            $this->assertEquals($bulk->user_id, $log->user_id);

            if (0 == $key) {
                $this->assertEquals(1, $log->deduce_quantity);
                $this->assertEquals(1, $log->before_quantity);
                $this->assertEquals(0, $log->after_quantity);
            } else {
                $this->assertEquals(1, $log->deduce_quantity);
                $this->assertEquals(2, $log->before_quantity);
                $this->assertEquals(1, $log->after_quantity);
            }
        }

        // 储位占用历史已释放
        $this->assertNotNull($stoargeHistory->refresh()->released_at);

        // 储位已释放
        $container->refresh();
        $this->assertNull($container->user_id);
        $this->assertNull($container->commodity_id);
        $this->assertNull($container->source);
        $this->assertNull($container->take_batch_id);
        $this->assertNull($container->take_batch_time);
        $this->assertFalse($container->is_transport);
    }

    /**
     * 完整的 测试大宗 transfer 非转运订单
     */
    public function testTransferOrderNonTransportSuccess()
    {
        factory(PackingMaterial::class, 3)->create();
        $bulk = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 10,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'maxcount' => 3000,
            'is_transport' => false,
        ]);

        // 占用储位
        factory(WarehouseStorageHistory::class)->create([
            'released_at' => null,
            'user_id' => $this->user->id,
            'container_id' => $container->id,
        ]);

        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => 'transfer',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'custom_channel' => 1,
        ]);

        $testCount = 10;
        $order->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => $testCount,
        ]));

        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'is_transport' => false,
        ]);

        for ($i = 0; $i < $testCount; $i++) {
            $storageBox = factory(WarehouseStorageBox::class)->create([
                'container_id' => $container,
            ]);

            $bulkWarehouseEntryBox = factory(InboundOrderBox::class)->create([
                'order_id' => $order->id,
                'entry_id' => $inboundOrder->id,
            ]);

            factory(InboundOrderBoxItem::class)->create([
                'count' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                'mounted_count' => 1,
                'real_count' => 1,
                'commodity_id' => $bulk->id,
                'box_id' => $bulkWarehouseEntryBox->id,
            ]);


            factory(InboundOrderWarehouseStorageBoxMap::class)->create([
                'bulk_storage_box_id' => $storageBox->id,
                'bulk_warehouse_entry_box_id' => $bulkWarehouseEntryBox->id,
            ]);

            $item = factory(WarehouseStorageBoxCommodity::class)->create([
                'commodity_id' => $bulk->id,
                'box_id' => $storageBox->id,
                'mounted_count' => 1,
                'count' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'warehouse_id' => 1,
                'put_on_at' => now()->subDays($i),
            ]);

            $container->take_batch_time = $item->put_on_at;
            $container->take_batch_id = $item->id;
            $container->save();
            Log::info('item:' . $item->id . '。index：' . $i);
        }

        $commodityWarehouse = $bulk->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = $testCount;
        $commodityWarehouse->sorting_count = 0;
        $commodityWarehouse->save();
        $order->confirm();

        // confirm 非转运单确认，商品数量 > 3, 自动分箱，状态为： STATE_WAITING_FOR_CONFIRM_SUB_BOX
        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX, $order->state);

        // 库存充足，生成了下架方案
        $this->assertTrue($order->refresh()->stock_sufficiency);
        $this->assertTrue(WarehouseStorageCommodityBacklog::where('source', WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
            ->where('commodity_id', $bulk->id)
            ->where('warehouse_id', $order->warehouse_id)
            ->where('source_id', $order->id)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->where('count', 1)
            ->exists());

        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->meta = [
            'tray_count' => '1'
        ];
        $order->save();

        // 打印拣货单
        $response = $this->adminSignIn()->get(route('admin.outbound-orders.print-pick-list', [
            'id' => $order->id,
        ]));
        $response->assertStatus(200);

        // 断言拣货单内容
        $response->assertJson([
            'data' => [
                'order' => [
                    'id' => $order->id,
                    'orderId' => $order->orderId,
                ],
                'commodities' => null,
                'pickLists' => [
                    $container->id => [
                        'count' => $testCount,
                        'total_mounted_count' => $testCount,
                        'commodity' => [
                            'barCode' => $bulk->barCode,
                        ],
                        'container' => [
                            'storage_area' => $container->storage_area,
                            'join_container_id' => $container->join_container_id
                        ]
                    ]
                ],
                'is_transport' => false
            ],
            'meta' => [],
            'message' => '操作成功',
            'code' => 200
        ]);

        // 出库
        $order->refresh();
        $order->runCharge();
        $bulk->refresh();
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_FINISHED);
        $this->assertEquals($bulk->commodityWarehouse(1)->total_mounted_count, 0);
        // 断言有出入库日志
        $logQuery = WarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->where('change_method', InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER)
            ->get();

        // 最后一条日志
        $logLatest = $logQuery->last();
        $this->assertEquals(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, $logLatest->event);
        $this->assertEquals(1, $logLatest->deduce_quantity);
        $this->assertEquals(1, $logLatest->before_quantity);
        $this->assertEquals(0, $logLatest->after_quantity);
        $this->assertEquals($bulk->user_id, $logLatest->user_id);

        // 第一条日志
        $logOldest = $logQuery->first();
        $this->assertEquals(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, $logOldest->event);
        $this->assertEquals(1, $logOldest->deduce_quantity);
        $this->assertEquals($testCount, $logOldest->before_quantity);
        $this->assertEquals($testCount - 1, $logOldest->after_quantity);
        $this->assertEquals($bulk->user_id, $logOldest->user_id);
    }
}
