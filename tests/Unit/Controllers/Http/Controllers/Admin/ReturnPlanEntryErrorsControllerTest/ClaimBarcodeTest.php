<?php

namespace Http\Controllers\Admin\ReturnPlanEntriesControllerTest;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\ReturnPlanEntryError;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ClaimBarcodeTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    use WithFaker;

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
     * client 创建产品时标识异常货物认领状态
     * @group ClaimBarcodeTest-testCreateChangeBarcode
     */
    public function testCreateCalimBarcode()
    {
        $userId = 80000;
        $warehouseId = 1;

        // 创建一条异常货物信息
        $barcode = $this->faker->regexify('A-Z\d{9}');
        $returnPlanEntryError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => $userId,
            'barcode' => $barcode,
            'new_barcode' => null,
            'state' => 'waiting_for_process',
            'count' => 1,
        ]);

        $commodity = factory(BulkCommodity::class)->make([
            'user_id' => $userId,
            'barCode' => $barcode,
            'state' => 'enabled',
        ]);
        $user = User::query()->find(80000);
        $response = $this->signIn($user)->post(route('bulk.commodities.store', $commodity->toArray()));
        $response->assertOk();

        //检查异常货物的状态
        $returnPlanEntryError->refresh();
        $this->assertEquals(ReturnPlanEntryError::CLAIM_STATE_NEW_CLAIM, $returnPlanEntryError->claim_state);
        $this->assertEquals(ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS, $returnPlanEntryError->state);
        $this->assertEquals($commodity->barCode, $returnPlanEntryError->barcode);
    }

    /**
     * @group ClaimBarcodeTest-testChangeBarcodePutAway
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
        $commodity2 = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        //创建异常货物
        $returnPlanEntryError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => $userId,
            'entry_id' => null,
            'barcode' => $commodity2->barCode,
            'new_barcode' => null,
            'count' => 2,
            'tracking' => $trackingNumber,
        ]);
        $returnPlanEntryError->state = ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS;
        $returnPlanEntryError->claim_state = ReturnPlanEntryError::CLAIM_STATE_NEW_CLAIM;
        $returnPlanEntryError->save();

        $storage = WarehousesStorage::query()->where([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ])->whereNull('commodity_id')->orderByDesc('id')->first();

        //换标上架
        $url = route('admin.return-plan-entry-errors.claim-barcode-put-away', [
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
        $this->assertEquals(ReturnPlanEntryError::STATE_BARCODE_CLAIMED, $returnPlanEntryError->state);
        $this->assertEquals(ReturnPlanEntryError::CLAIM_STATE_END_CLAIM, $returnPlanEntryError->claim_state);

        //验证库存数据
        $bulkCommodityContainer = BulkWarehouseStorage::query()->where([
            'warehouse_id' => 1,
            'container_id' => $storage['container_id'],
            'storage_area' => $storage['storage_area'],
            'commodity_id' => $commodity2->id,
        ])->first();
        // 验证库存
        $this->assertEquals($bulkCommodityContainer->getTotalMountedCountAttribute(), 2);

        //检查出入库日志
        $bulkLog = BulkWarehouseInventoryLog::query()->where(['commodity_id' => $commodity2->id])->orderByDesc('created_at')->get();
        $this->assertGreaterThanOrEqual(1, $bulkLog->count());
        $this->assertEquals(2, $bulkLog[0]->after_quantity);
    }
}
