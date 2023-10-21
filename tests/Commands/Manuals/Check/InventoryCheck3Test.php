<?php

namespace Tests\Commands\Manuals\Check;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\User;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Tests\FeatureTestCase;

class InventoryCheck3Test extends FeatureTestCase
{
    use DatabaseTransactions;

    private Commodity $commodity;
    private BulkCommodity $bulkCommodity;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->user = $user;
        $this->prepareData();
    }

    /**
     * 初始化大宗和小包商品，并设置一定的库存
     */
    private function prepareData()
    {
        // 创建一条大转小，互相的匹配
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        // 设置当前的库存，不为 3
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'maxcount' => 10000,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 300,
            'mounted_count' => 300,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerData = [
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ];

        //构建多个空储位，并初始化数据
        $containers = factory(BulkWarehouseStorage::class, 50)->create($containerData);
        $this->mockDispatch([], $containers->toArray());
        $this->mockMessageServer();
        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 1, [
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 100,
            'from' => 'special_admin_scatter_putaway',
        ]);

        $this->commodity = $commodity;
        $this->bulkCommodity = $bulkCommodity;
    }

    /**
     * 测试大转小，小转大
     */
    public function testBulkAndCommodityChange()
    {
        $requestId = str_random(10);
        $logCorrect1 = factory(BulkWarehouseInventoryLog::class)->create([
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'change_method' => InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => 1,
            'request_id' => $requestId
        ]);
        $logCorrect2 = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'request_id' => $requestId
        ]);
        $logError = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'request_id' => str_random(10)
        ]);


        $this->artisan("inventory:check-3")
            ->assertExitCode(0);
        $this->assertStringNotContainsString(
            $logCorrect1->id,
            file_get_contents(storage_path('logs/inventory-check-3.log'))
        );
        $this->assertStringNotContainsString(
            $logCorrect2->id,
            file_get_contents(storage_path('logs/inventory-check-3.log'))
        );
        //  断言在日志中，能看到不匹配的那一条
        $this->assertStringContainsString(
            $logError->id,
            file_get_contents(storage_path('logs/inventory-check-3.log'))
        );
    }

    /**
     * @return void
     * 退仓上架
     */
    public function testReturnPlan()
    {
        $bulkCommodity2 = factory(BulkCommodity::class)->create();
        $warehouseId = 1;
        $barcodes = array(
            0 =>
                array(
                    'barcode' => $this->bulkCommodity->barcode,
                    'count' => 22,
                    'height' => '14.00',
                    'length' => '90.00',
                    'width' => '48.00',
                    'weight' => '10500.00',
                    'return_scan' => 1,
                ),
        );
        BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            '2440060286',
            [],
            false
        );
        $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', [
            'isTruck' => false,
            'isInboundFirst' => false,
            'tracking' => '2440060286',
            'barcodes' => $barcodes,
            'unExistBarcodes' => []
        ]);

        $response->assertStatus(200);
        $logCorrect = BulkWarehouseInventoryLog::latest('id')->first();

        BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            '2440060287',
            [],
            false
        );
        $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', [
            'isTruck' => false,
            'isInboundFirst' => false,
            'tracking' => '2440060287',
            'barcodes' => array(
                0 =>
                    array(
                        'barcode' => $bulkCommodity2->barcode,
                        'count' => 22,
                        'height' => '14.00',
                        'length' => '90.00',
                        'width' => '48.00',
                        'weight' => '10500.00',
                        'return_scan' => 1,
                    ),
            ),
            'unExistBarcodes' => []
        ]);
        $response->assertStatus(200);
        $logError = BulkWarehouseInventoryLog::latest('id')->first();
        $logError->add_quantity = 2; //修改出入库记录的出库数量为2
        $logError->save();

        $this->runAndCheck($logError, $logCorrect);
    }

    public function testBulkOrder()
    {
        $orders = factory(BulkOutboundOrder::class, 2)->create([
            'type' => 'customer_label',
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $this->bulkCommodity->id,
            'count' => 1,
            'delivery_id' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $orders->first()->id
            ])
        ]);
        $logCorrect = factory(BulkWarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 1,
            'order_id' => $orders->first()->id,
            'order_no' => $orders->first()->orderId,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => 1,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $this->bulkCommodity->id,
            'count' => 1,
            'delivery_id' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $orders->last()->id
            ])
        ]);
        $logError = factory(BulkWarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 2,
            'order_id' => $orders->last()->id,
            'order_no' => $orders->last()->orderId,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => 1,
        ]);

        $this->runAndCheck($logError, $logCorrect);
    }

    public function testBulkEntry()
    {
        $entries = factory(BulkWarehouseEntry::class, 2)->create([
            'state' => BulkWarehouseEntry::STATE_ON_SHELVES,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $this->bulkCommodity->id,
            'mounted_count' => 1,
            'box_id' => factory(BulkWarehouseEntryBox::class)->create([
                'entry_id' => $entries->first()->id
            ])
        ]);
        $logCorrect = factory(BulkWarehouseInventoryLog::class)->create([
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'entry_id' => $entries->first()->id,
            'entry_no' => $entries->first()->orderId,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => 1,
        ]);

        factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $this->bulkCommodity->id,
            'count' => 1,
            'box_id' => factory(BulkWarehouseEntryBox::class)->create([
                'entry_id' => $entries->last()->id
            ])
        ]);
        $logError = factory(BulkWarehouseInventoryLog::class)->create([
            'add_quantity' => 2,
            'deduce_quantity' => 0,
            'entry_id' => $entries->last()->id,
            'entry_no' => $entries->last()->orderId,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => 1,
        ]);
        $this->runAndCheck($logError, $logCorrect);
    }


    public function testDiscard()
    {
        $discards = factory(BulkCommodityDiscard::class, 2)->create([
            'commodity_id' => $this->bulkCommodity->id,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'count' => 1
        ]);
        $logCorrect = factory(BulkWarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 1,
            'meta' => ['discard_id' => $discards->first()->id],
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => 1,
        ]);
        $logError = factory(BulkWarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 2,
            'meta' => ['discard_id' => $discards->last()->id],
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
            'commodity_id' => $this->bulkCommodity->id,
            'warehouse_id' => 1,
        ]);
        $this->runAndCheck($logError, $logCorrect);
    }


    public function testOutboundOrder()
    {
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order1,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $this->commodity->id,
            'count' => 1,
        ]);
        $logCorrect = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'remark' => "出库单单号：" . $order1->orderId,
        ]);
        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order2,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $this->commodity->id,
            'count' => 1,
        ]);
        $logError = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 2,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'remark' => "出库单单号：" . $order2->orderId,
        ]);

        $this->runAndCheck($logError, $logCorrect);
    }

    public function testReturnOrder()
    {
        $order1 = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order1,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $this->commodity->id,
            'count' => 1,
        ]);
        $item->meta = ['mount_count' => 1];
        $item->save();
        $logCorrect = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'remark' => $order1->orderId,
        ]);
        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order2,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $this->commodity->id,
            'count' => 1,
        ]);
        $logError = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 0,
            'deduce_quantity' => 2,
            'change_method' => InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'remark' => $order2->orderId,
        ]);

        $this->runAndCheck($logError, $logCorrect);
    }

    public function testWarehouseEntryLog()
    {
        $entries = factory(WarehouseEntry::class, 2)->create([
            'state' => WarehouseEntry::STATE_ON_SHELVES,
        ]);
        $stockTake1 = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_FINISHED,
            'source_id' => $entries->first()->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ]);
        $stockTake1->changeState(WarehouseEntriesStocktake::STATUS_FINISHED);
        $stockTake2 = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_FINISHED,
            'source_id' => $entries->last()->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ]);
        $stockTake2->changeState(WarehouseEntriesStocktake::STATUS_FINISHED);
        factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $this->commodity->id,
            'count' => 1,
            'stocktake_id' => $stockTake1->id,
            'warehouse_id' => 1,
        ]);
        factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $this->commodity->id,
            'count' => 1,
            'stocktake_id' => $stockTake2->id,
            'warehouse_id' => 1,
        ]);

        $logCorrect = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'change_method' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'remark' => $entries->first()->entryId,
        ]);

        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $this->commodity->id,
            'count' => 1,
            'box_id' => factory(WarehouseEntryBox::class)->create([
                'entry_id' => $entries->last()->id
            ])
        ]);
        $logError = factory(WarehouseInventoryLog::class)->create([
            'add_quantity' => 2,
            'deduce_quantity' => 0,
            'change_method' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'commodity_id' => $this->commodity->id,
            'warehouse_id' => 1,
            'remark' => $entries->last()->entryId,
        ]);
        $this->runAndCheck($logError, $logCorrect);
    }

    /**
     * @param mixed $logError
     * @param mixed $logCorrect
     * @return void
     */
    public function runAndCheck(mixed $logError, mixed $logCorrect): void
    {
        $this->artisan("inventory:check-3")
            ->assertExitCode(0);
        //断言在日志中，能看到不匹配的那一条
        $this->assertStringContainsString(
            $logError->id,
            file_get_contents(storage_path('logs/inventory-check-3.log'))
        );
        //断言在日志中, 看不到匹配的那一条
        $this->assertStringNotContainsString(
            $logCorrect->id,
            file_get_contents(storage_path('logs/inventory-check-3.log'))
        );
    }
}
