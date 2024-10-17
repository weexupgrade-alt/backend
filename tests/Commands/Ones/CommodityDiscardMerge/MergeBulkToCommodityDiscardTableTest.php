<?php

namespace Tests\Commands\Ones\CommodityDiscardMerge;

use App\BulkCommodityDiscard;
use App\BulkCommodityDiscardRecord;
use App\Commodity;
use App\CommodityDiscard;
use App\CommodityDiscardRecord;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class MergeBulkToCommodityDiscardTableTest extends FeatureTestCase
{
    private $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::query()->first();
    }

    /**
     * 合并大宗弃置数据到小包 - 成功
     * @test
     * @group feature/commands
     */
    public function testAddContainerIdSuccess()
    {
        for ($i = 0; $i < 10; $i++) {
            $commodity = factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ]);

            // 创建大宗弃置订单
            factory(BulkCommodityDiscard::class)->create([
                'commodity_id' => $commodity->id,
                'user_id' => $this->user->id,
                'warehouse_id' => $this->user->default_warehouse,
            ]);

            // 创建大宗商品弃置记录
            factory(BulkCommodityDiscardRecord::class)->create([
                'barCode' => $commodity->barCode,
                'user_id' => $this->user->id,
                'warehouse_id' => $this->user->default_warehouse,
            ]);
        }

        // 合并到小包弃置
        $this->artisan('ones:commodity-discard-merge:merge-bulk-to-commodity-table')->assertSuccessful();

        // 断言是否添加成功
        $this->assertEquals(10, CommodityDiscard::query()->count());
        $this->assertEquals(10, CommodityDiscardRecord::query()->count());
    }
}
