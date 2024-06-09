<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class ExpandNonTransportBulkWarehouseStorageCommandTest extends FeatureTestCase
{
    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 展开包含多个 SKU 的大宗储位 - 成功
     * @test
     * @group feature/commands
     */
    public function testExpandSuccess()
    {
        for ($i = 0; $i < 10; $i++) {
            self::crateContainerHasMuiltSkus($this->user->id);
        }

        // 执行展开脚本
        $this->artisan('ones:bulkWarehouse3:expand-non-transport-bulk-warehouse-storage')->assertSuccessful();

        // 更新物化视图
        DB::statement("REFRESH MATERIALIZED VIEW bulk_storage_commodities_matview;");

        // 查询包含多个 SKU 的储位
        $queryMuiltSkuContainerSql = <<<EOF
            SELECT
                container_id,
                array_agg(commodity_id) AS commodity_ids,
                sum(mounted_count) AS total_mounted_count,
                array_agg(DISTINCT type) AS distinct_types
            FROM
                bulk_storage_commodities_matview
            WHERE
                type IN ('box', 'truck')
            GROUP BY
                container_id
            HAVING
                count(commodity_id) > 1
            ORDER BY container_id ASC;
        EOF;
        $res = DB::select($queryMuiltSkuContainerSql);

        // 断言已经不存在包含多个 SKU 的储位
        $this->assertEquals(0, count($res));

        // 测试回滚
        $this->artisan('ones:bulkWarehouse3:expand-non-transport-bulk-warehouse-storage --rollback=1')->assertSuccessful();

        // 更新物化视图
        DB::statement("REFRESH MATERIALIZED VIEW bulk_storage_commodities_matview;");

        $res = DB::select($queryMuiltSkuContainerSql);

        // 断言存在包含多个 SKU 的储位
        $this->assertEquals(10, count($res));
    }

    private static function crateContainerHasMuiltSkus(int $userId)
    {
        // 构造大宗商品
        $bulkCommodity1 = factory(BulkCommodity::class)->create();
        $bulkCommodity2 = factory(BulkCommodity::class)->create();
        $bulkCommodity3 = factory(BulkCommodity::class)->create();
        $bulkCommodity4 = factory(BulkCommodity::class)->create();

        // 给储位1箱子1放入商品1
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity1->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $userId,
                    'source' => BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                ]),
            ]),
            'mounted_count' => 88,
        ]);

        // 箱子1
        $box1 = $bulkStorageBoxItem->box;

        // 储位1
        $container1 = $bulkStorageBoxItem->box->container;

        // 给储位1的箱子1放入商品2
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity2->id,
            'box_id' => $box1->id,
            'mounted_count' => 88,
        ]);

        // 构造箱子2
        $box2 = factory(BulkStorageBox::class)->create([
            'container_id' => $container1->id,
        ]);

        // 给储位1箱子2放入商品3
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity3->id,
            'box_id' => $box2->id,
            'mounted_count' => 88,
        ]);

        // 给储位1箱子2放入商品3
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity4->id,
            'box_id' => $box2->id,
            'mounted_count' => 88,
        ]);
    }
}
