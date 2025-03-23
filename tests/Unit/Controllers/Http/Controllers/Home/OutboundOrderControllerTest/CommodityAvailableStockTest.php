<?php

namespace Http\Controllers\Home\OutboundOrderControllerTest;

use App\Commodity;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;
use Tests\Unit\Services\GeneralParameterValidationParamsTest;

class CommodityAvailableStockTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @group CommodityAvailableStockTest_Index
     */
    public function testIndex()
    {
        $user = User::query()->find(80000);
        $resposne = $this->signIn($user)->post(route('home.outbound-orders.commodity_available_stock'));
        $resposne->assertStatus(400);

        $resposne = $this->signIn($user)->post(route('home.outbound-orders.commodity_available_stock'), [
            'multiSkuOrBarCode' => 'abc'
        ]);
        $resposne->assertStatus(200);

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 储位表
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 箱子表
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        // 箱子物品表
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'mounted_count' => 20,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $box->id,
        ]);
        $response = $this->signIn($user)->post(route('home.outbound-orders.commodity_available_stock'), [
            'multiSkuOrBarCode' => (string)$commodity->SKU
        ]);
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, count($content['data']['commodity']));
        //锁定数为 0
        $this->assertEquals(0, $content['data']['commodity'][0]['in_stock_count_detail']['lock_total_count']);
        //总库存为 20
        $this->assertEquals(20, $content['data']['commodity'][0]['in_stock_count']);
    }
}
