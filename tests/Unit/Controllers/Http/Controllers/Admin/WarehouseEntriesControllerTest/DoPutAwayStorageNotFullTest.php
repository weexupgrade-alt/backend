<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\Commodity;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class DoPutAwayStorageNotFullTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * 测试流通区不满的时候，直接上架密集区
     * @return void
     */
    public function testNotFullDoPutAway()
    {
        $commodity1 = factory(Commodity::class)->create();
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
        ]);
        // 清点10个
    }
}
