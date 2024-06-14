<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\BulkCommodity;
use App\User;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class SetBulkCommoditiesWarehouseAreaAsStackCommandTest extends FeatureTestCase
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
     * 设置大宗商品发货区域为密集区发货 - 成功
     * @test
     * @group feature/commands
     */
    public function testSetAreaAsStackSuccess()
    {
        for ($i = 0; $i < 10; $i++) {
            factory(BulkCommodity::class)->create([
                'user_id' => $this->user->id
            ]);
        }

        // 执行设置脚本
        $this->artisan('ones:bulkWarehouse3:set-bulk-commodities-warehouse-area-as-stack')->assertSuccessful();
        $this->assertEquals(20, WarehouseCommoditiesArea::query()->count());

        // 测试回滚
        $this->artisan('ones:bulkWarehouse3:set-bulk-commodities-warehouse-area-as-stack --rollback=1')->assertSuccessful();
        $this->assertEquals(0, WarehouseCommoditiesArea::query()->count());
    }
}
