<?php

namespace Tests\Feature\Admin;

use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\WarehouseEntry;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use App\BulkCommodity;
use App\User;
use Database\Seeders\TestingSeeder;

class BulkWarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

        $this->user = $user;
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'et',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'ea',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'blanditiis',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aliquam',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'mollitia',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aut',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga1',
                'state' => 'disabled',
            ]
        ]);
    }

    /**
     * 大宗头程校验：卡车 + 非转运 批次，必填实到卡板数
     */
    public function testPutawayMustHaveArrived()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        // 先创建一个大宗入库单
        $bulkEntry = factory(BulkWarehouseEntry::class)->create([
            'state' => WarehouseEntry::STATE_CONFIRMED
        ]);

        $response = $this->adminSignIn()->post(route('admin.bulk-warehouse-entries.do-put-away'), [
            'id' => $bulkEntry->id,
            'isTruck' => true,
            'isTransport' => false,
        ]);
        $response->assertStatus(400);
        $response->assertSee('实到卡板数必填');
    }

    /**
     * 查询大宗库存 - 成功
     * @test
     * @group feature/admin
     */
    public function testGetBulkWarehouseCommoditiesSuccess()
    {
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'barCode' => 'fuga',
                'categoryId' => 1,
                'isEnabled' => true,
                'warehouseId' => 1,
                'userId' => $this->user->id,
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 查询大宗库存 - 并校验各个类型的库存数量是否正确
     * @test
     * @group feature/admin
     */
    public function testGetBulkWarehouseCommoditiesCheckCount()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 初始化非转运库存 100
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id,
                    'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
                ]),
            ]),
            'mounted_count' => 88,
        ]);

        // 初始化转运库存 200
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
                    'user_id' => $this->user->id,
                    'source' => BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
                ]),
            ]),
            'mounted_count' => 99,
        ]);

        // 初始化分拣锁定库存 10
        BulkCommodityWarehouse::updateOrCreate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ], [
            'sorting_count' => 10
        ]);

        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'multiSkuOrBarCode' => $bulkCommodity->barCode,
                'warehouseId' => 1,
                'userId' => $this->user->id,
            ])
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 断言各个库存情况
        $this->assertEquals(187, $data['in_stock_count']);
        $this->assertEquals(88, $data['in_stock_count_detail']['bulk_warehouse_entry']);
        $this->assertEquals(0, $data['in_stock_count_detail']['from_commodity']);
        $this->assertEquals(99, $data['in_stock_count_detail']['return_plan_entry']);
        $this->assertEquals(187, $data['in_stock_count_detail']['total']);
        $this->assertEquals(10, $data['in_stock_count_detail']['sorting_count']);
        $this->assertEquals(99, $data['in_stock_count_detail']['transport']);
        $this->assertEquals(88, $data['in_stock_count_detail']['non_transport']);
        $this->assertEquals(78, $data['in_stock_count_detail']['non_transport_available']);
    }
}
