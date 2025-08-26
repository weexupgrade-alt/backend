<?php

namespace MultiCurrency;

use App\Commodity;
use App\InboundOrder;
use App\OutboundOrder;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class CurrencyStorageTraitsTest extends \Tests\TestCase
{
    // 回滚测试数据
    use RefreshDatabase;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    private $warehouse;
    private $user_id = 80000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminUserSeeder::class);
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });

        $this->warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $this->artisan('migrate');
    }

    /**
     * @group currency-create-test-ok
     * @return void
     */
    public function testWarehouseEntryCreate()
    {
        $warehouseEntry = new InboundOrder();
        $warehouseEntry->warehouse_id = $this->warehouse->id;
        $warehouseEntry->user_id = $this->user_id;
        $warehouseEntry->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $warehouseEntry->currency);

        $warehouseEntry = InboundOrder::query()->find($warehouseEntry->id);
        $this->assertEquals(Warehouse::CURRENCY_CAD, $warehouseEntry->currency);
    }

    /**
     * @group currency-create-test-ok
     * @return void
     */
    public function testBulkStorageHistoryCreate()
    {
        $storage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouse->id,
        ]);
        $bulkStorageHistory = new WarehouseStorageHistory();
        $bulkStorageHistory->container_id = $storage->id;
        $bulkStorageHistory->user_id = $this->user_id;
        $bulkStorageHistory->type = 'box';
        $bulkStorageHistory->held_at = now();
        $bulkStorageHistory->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkStorageHistory->currency);

        $bulkStorageHistory = WarehouseStorageHistory::query()->find($bulkStorageHistory->id);

        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkStorageHistory->currency);
    }

    /**
     * @group currency-create-test-ok
     * @return void
     */
    public function testReturnOrderCreate()
    {
        $returnOrder = new ReturnOrder();
        $returnOrder->warehouse_id = $this->warehouse->id;
        $returnOrder->shipping_channel_key = '123';
        $returnOrder->user_id = $this->user_id;

        $returnOrder->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $returnOrder->currency);

        $returnOrder = ReturnOrder::query()->find($returnOrder->id);

        $this->assertEquals(Warehouse::CURRENCY_CAD, $returnOrder->currency);
    }

    /**
     * @group currency-create-test-ok
     * @return
     */
    public function testBulkWarehouseEntries()
    {
        $bulkWarehouseEntry = new InboundOrder();
        $bulkWarehouseEntry->warehouse_id = $this->warehouse->id;
        $bulkWarehouseEntry->user_id = $this->user_id;

        $bulkWarehouseEntry->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkWarehouseEntry->currency);

        $bulkWarehouseEntry = InboundOrder::query()->find($bulkWarehouseEntry->id);
        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkWarehouseEntry->currency);
    }

    /**
     * @group currency-create-test-ok-zpc
     * @return void
     */
    public function testWarehousesStorageCommodityCreate()
    {
        $storage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'maxcount' => 1000,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commodity = factory(Commodity::class)->create();
        $warehouseStorageCommodity = new WarehouseStorageBoxCommodity();
        $warehouseStorageCommodity->container_id = $storage->container_id;
        $warehouseStorageCommodity->user_id = $this->user_id;
        $warehouseStorageCommodity->commodity_id = $commodity->id;
        $warehouseStorageCommodity->count = 23;
        $warehouseStorageCommodity->put_on_at = now();
        $warehouseStorageCommodity->warehouse_id = $this->warehouse->id;
        $warehouseStorageCommodity->mounted_count = 100;
        $warehouseStorageCommodity->storage_area = Warehouse::AREA_RACK;
        $warehouseStorageCommodity->box_id = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ])->id;
        $warehouseStorageCommodity->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $warehouseStorageCommodity->currency);
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()->find($warehouseStorageCommodity->id);
        $this->assertEquals(Warehouse::CURRENCY_CAD, $warehouseStorageCommodity->currency);
    }

    /**
     * @group currency-create-test-ok
     * @return
     */
    public function testReturnPlanEntries()
    {
        $returnPlanEntry = new ReturnPlanEntry();
        $returnPlanEntry->warehouse_id = $this->warehouse->id;
        $returnPlanEntry->user_id = $this->user_id;
        $returnPlanEntry->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $returnPlanEntry->currency);
        $returnPlanEntry = ReturnPlanEntry::query()->find($returnPlanEntry->id);
        $this->assertEquals(Warehouse::CURRENCY_CAD, $returnPlanEntry->currency);
    }

    /**
     * @group currency-create-test-ok
     * @return
     */
    public function testBulkOutboundOrders()
    {
        $bulkOutboundOrder = new OutboundOrder();
        $bulkOutboundOrder->user_id = $this->user_id;
        $bulkOutboundOrder->warehouse_id = $this->warehouse->id;
        $bulkOutboundOrder->order_type = OutboundOrder::TYPE_BILL_TO_THIRD;

        $bulkOutboundOrder->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkOutboundOrder->currency);
        $bulkOutboundOrder = OutboundOrder::query()->find($bulkOutboundOrder->id);
        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkOutboundOrder->currency);
    }

    /**
     * @group currency-create-test-ok
     * @return void
     */
    public function testOutboundOrders()
    {
        $outboundOrder = new OutboundOrder();
        $outboundOrder->warehouse_id = $this->warehouse->id;
        $outboundOrder->user_id = $this->user_id;

        $outboundOrder->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $outboundOrder->currency);
        $outboundOrder = OutboundOrder::query()->find($outboundOrder->id);
        $this->assertEquals(Warehouse::CURRENCY_CAD, $outboundOrder->currency);
    }

    /**
     * @group currency-create-test-ok
     * @return void
     */
    public function testBulkWarehousePutCommodityBatch()
    {
        $bulkCommodity = factory(Commodity::class)->create();

        $bulkWarehousePutStorageBatch = new PutawayWarehouseStorageBatch();
        $bulkWarehousePutStorageBatch->user_id = $this->user_id;
        $bulkWarehousePutStorageBatch->warehouse_id = $this->warehouse->id;
        $bulkWarehousePutStorageBatch->source = 'test-source';
        $bulkWarehousePutStorageBatch->put_at = now();
        $bulkWarehousePutStorageBatch->save();

        $bulkWarehousePutCommodityBatch = new PutawayWarehouseCommodityBatch();
        $bulkWarehousePutCommodityBatch->parent_batch_id = $bulkWarehousePutStorageBatch->id;
        $bulkWarehousePutCommodityBatch->commodity_id = $bulkCommodity->id;
        $bulkWarehousePutCommodityBatch->save();

        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkWarehousePutCommodityBatch->currency);
        $bulkWarehousePutCommodityBatch = PutawayWarehouseCommodityBatch::query()->find($bulkWarehousePutCommodityBatch->id);
        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkWarehousePutCommodityBatch->currency);
    }
}
// @codingStandardsIgnoreEnd
