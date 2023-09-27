<?php

namespace Ones\Warehouse3;

use App\Commodity;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class InitCommodityAreaTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * @test
     * @group test-commands-ones-warehouse3-init-commodity-area
     * @return void
     */
    public function testHandle()
    {
        // 创建两个商品
        factory(Commodity::class)->create();
        factory(Commodity::class)->create();
        factory(Commodity::class)->create();
        // 创建两个仓库
        factory(Warehouse::class)->create();
        factory(Warehouse::class)->create();

        $this->artisan('ones:warehouse3:init-commodity-area');

        $commodityCount = Commodity::query()->count();
        $warehouseCount = Warehouse::query()->count();
        $count = WarehouseCommoditiesArea::query()->count();
        $this->assertEquals(intval($commodityCount * $warehouseCount), $count);
    }
}
