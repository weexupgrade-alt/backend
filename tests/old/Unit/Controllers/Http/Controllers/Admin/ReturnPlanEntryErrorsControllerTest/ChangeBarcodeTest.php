<?php

namespace Http\Controllers\Admin\ReturnPlanEntriesControllerTest;

use App\Commodity;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\ReturnPlanEntryError;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\MockData;
use Tests\old\Traits\SignIn;

class ChangeBarcodeTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;
    use MockData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($this->getChargeNamesMockData());
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * client 申请异常货物
     * @group ChangeBarcodeTest-testCreateChangeBarcode
     */
    public function testCreateChangeBarcode()
    {
        $userId = 80000;
        $warehouseId = 1;
        $trackingNumber = 'tracking-number-001';
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        // 创建一个退仓头程
        $entry = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'is_truck' => true,
            'is_inbound_first' => true,
            'warehouse_id' => $warehouseId,
        ]);
        // 创建退仓箱子
        $entryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'trackingNumber' => $trackingNumber,
            'is_inbound_first' => false,
        ]);
        // 创建箱子物品
        $entryBoxItem = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'mounted_count' => 2,
        ]);
        factory(WarehouseStorageBox::class)->create([
            'tracking_no' => $trackingNumber
        ]);
        //创建异常货物
        $returnPlanEntryError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => 80000,
            'entry_id' => $entry->id,
            'barcode' => 'abc_barcode',
            'new_barcode' => '',
            'count' => 2,
        ]);

        $user = User::query()->find(80000);
        $response = $this->signIn($user)->patch('return-plan/errors/' . $returnPlanEntryError->id, [
            'action' => 'change-barcode',
            'new_barcode' => $commodity->barCode
        ]);
        $response->assertOk();

        //检查异常货物的状态
        $returnPlanEntryError->refresh();
        $this->assertEquals(ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE, $returnPlanEntryError->state);
        $this->assertEquals($commodity->barCode, $returnPlanEntryError->new_barcode);
    }

    /**
     * @group ChangeBarcodeTest-testChangeBarcodePutAway
     */
    public function testChangeBarcodePutAway()
    {
        $userId = 80000;
        $warehouseId = 1;
        $trackingNumber = 'tracking-number-001';
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        // 创建一个退仓头程
        $entry = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'is_truck' => true,
            'is_inbound_first' => true,
            'warehouse_id' => $warehouseId,
        ]);
        // 创建退仓箱子
        $entryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'trackingNumber' => $trackingNumber,
            'is_inbound_first' => false,
        ]);
        // 创建箱子物品
        $entryBoxItem = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'mounted_count' => 2,
        ]);
        //创建异常货物
        $returnPlanEntryError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => $userId,
            'entry_id' => null,
            'barcode' => 'abc_barcode',
            'new_barcode' => $commodity->barCode,
            'count' => 2,
            'tracking' => $trackingNumber,
        ]);
        $returnPlanEntryError->state = ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE;
        $returnPlanEntryError->save();

        $storage = WarehouseStorage::query()->where([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ])->whereNull('commodity_id')->orderByDesc('id')->first();

        //换标上架
        $url = route('admin.return-plan-entry-errors.charge-barcode-put-away', [
            'id' => $returnPlanEntryError->id,
        ]);
        $params = [
            'shelves_data' => [
                [
                    'storage_area' => $storage['storage_area'],
                    'container_id' => $storage['container_id'],
                    'count' => 2,
                    'maxcount' => '300',
                ]
            ]
        ];
        $response = $this->adminSignIn()->post($url, $params);
        $response->assertOk();

        //检查任务状态
        $returnPlanEntryError->refresh();
        $this->assertEquals(ReturnPlanEntryError::STATE_BARCODE_CHANGED, $returnPlanEntryError->state);

        //验证库存数据
        $bulkCommodityContainer = WarehouseStorage::query()->where([
            'warehouse_id' => 1,
            'container_id' => $storage['container_id'],
            'storage_area' => $storage['storage_area'],
            'commodity_id' => $commodity->id,
        ])->first();
        // 验证库存
        $this->assertEquals($bulkCommodityContainer->getTotalMountedCountAttribute(), 2);
        $this->assertEquals($commodity->commodityWarehouse(1)->total_mounted_count, 2);

        //检查出入库日志
        $bulkLog = WarehouseInventoryLog::query()->where(['commodity_id' => $commodity->id])->orderByDesc('created_at')->get();
        $this->assertGreaterThanOrEqual(1, $bulkLog->count());
        $this->assertEquals(2, $bulkLog[0]->after_quantity);
    }
}
