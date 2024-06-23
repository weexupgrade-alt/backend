<?php

namespace Http\Controllers\Admin\ReturnPlanEntriesControllerTest;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\ReturnPlanEntryError;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ChangeBarcodeTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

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
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => 'CHARGE_NAME_CATEGORY',
                    'name' => 'CHARGE_NAME_CATEGORY',
                ],
                [
                    'key' => 'CHARGE_NAME_INBOUND_FIRST',
                    'chinese_name' => 'CHARGE_NAME_INBOUND_FIRST',
                    'name' => 'CHARGE_NAME_INBOUND_FIRST',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                    'name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_CHECK',
                    'chinese_name' => 'CHARGE_NAME_CHECK',
                    'name' => 'CHARGE_NAME_CHECK',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                    'name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                    'name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                    'name' => 'CHARGE_NAME_BUSY_SEASON',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
                [
                    'key' => 'CHARGE_NAME_DISCARD',
                    'chinese_name' => 'CHARGE_NAME_DISCARD',
                    'name' => 'CHARGE_NAME_DISCARD',
                ],
                [
                    'key' => 'CHARGE_NAME_TAKE_PHOTO',
                    'chinese_name' => 'CHARGE_NAME_TAKE_PHOTO',
                    'name' => 'CHARGE_NAME_TAKE_PHOTO',
                ]
            ]);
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
        $commodity = factory(BulkCommodity::class)->create([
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
        factory(BulkStorageBox::class)->create([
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
        $this->assertEquals(ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE,$returnPlanEntryError->state);
        $this->assertEquals($commodity->barCode,$returnPlanEntryError->new_barcode);
    }

    /**
     * @group ChangeBarcodeTest-testChangeBarcodePutAway
     */
    public function testChangeBarcodePutAway()
    {
        $userId = 80000;
        $warehouseId = 1;
        $trackingNumber = 'tracking-number-001';
        $commodity = factory(BulkCommodity::class)->create([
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
        factory(BulkStorageBox::class)->create([
            'tracking_no' => $trackingNumber
        ]);
        //创建异常货物
        $returnPlanEntryError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => $userId,
            'entry_id' => $entry->id,
            'barcode' => 'abc_barcode',
            'new_barcode' => $commodity->barCode,
            'count' => 2,
        ]);
        $returnPlanEntryError->state = ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE;
        $returnPlanEntryError->save();

        $storage = WarehousesStorage::query()->where([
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

        //验证小转大库存数据
        $bulkCommodityContainer = BulkWarehouseStorage::query()->where([
            'warehouse_id' => 1,
            'container_id' => $storage['container_id'],
            'storage_area' => $storage['storage_area'],
            'commodity_id' => $commodity->id,
        ])->first();
        // 验证库存
        $this->assertEquals($bulkCommodityContainer->getTotalMountedCountAttribute(), 2);
        $this->assertEquals($commodity->commodityWarehouse(1)->total_mounted_count, 2);

        //检查出入库日志
        $bulkLog = BulkWarehouseInventoryLog::query()->where(['commodity_id' => $commodity->id])->orderByDesc('created_at')->get();
        $this->assertGreaterThanOrEqual(1, $bulkLog->count());
        $this->assertEquals(2, $bulkLog[0]->after_quantity);
    }
}
