<?php

namespace Tests\Commands\Ones\Release\Acl;

use App\Commodity;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\User;
use App\WarehouseInventoryLog;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\FeatureTestCase;

class InitWarehouseCommodityAndUserRelationTest extends FeatureTestCase
{
    use RefreshDatabase;

    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /** @test */
    public function itExecutesTheCommandAndSavesData()
    {
        $commodities = [];
        for ($i = 0; $i < 11; $i++) {
            $commodity = factory(Commodity::class)->create();

            factory(WarehouseInventoryLog::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $commodity->user->default_warehouse,
            ]);

            factory(WarehouseInventoryLog::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $commodity->user->default_warehouse,
            ]);

            $commodities[] = $commodity;
        }

        // 运行命令
        $this->artisan('one:release:acl:init-warehouse-commodity-and-user-relation-20250519')
            ->assertExitCode(Command::SUCCESS);

        $this->artisan('one:release:acl:init-warehouse-commodity-and-user-relation-20250519 --save=1')
            ->assertExitCode(Command::SUCCESS);


        foreach ($commodities as $commodity) {
            $this->assertEquals(1, WarehouseCommodity::query()
                ->where('commodity_id', $commodity->id)
                ->where('warehouse_id', $commodity->user->default_warehouse)
                ->count());

            $this->assertEquals(1, WarehouseUser::query()
                ->where('warehouse_id', $commodity->user->default_warehouse)
                ->where('user_id', $commodity->user->id)
                ->count());
        }
    }
}
