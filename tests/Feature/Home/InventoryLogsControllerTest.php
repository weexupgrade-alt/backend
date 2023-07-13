<?php

namespace Tests\Feature\Home;

use App\Commodity;
use App\InventoryLog;
use App\User;
use App\WarehouseInventoryLog;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class InventoryLogsControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->mockUserPanel([]);
        $this->user = $user;
    }

    /**
     * 测试小包出入库日志列表
     */
    public function testInventoryLog()
    {
        // 主要为了确保，切换新表，也能正常读取数据
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'rem',
            'state' => 'enabled',
        ]);
        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
            ]))
            ->assertSee($log->id);
    }
}
