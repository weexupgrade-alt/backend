<?php

namespace Http\Controllers\Home\WarehouseEntriesControllerTest;

use App\ReturnOrder;
use App\User;
use App\WarehouseEntry;
use App\WarehouseEntriesStocktake;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class FilterStockingStateTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

    // 主要 测试清点中状态的筛选情况
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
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
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $this->artisan('migrate');
    }

    /**
     * @test
     * @group home-filter-warehouse-entry-order-stocking-test
     * @return void
     */
    public function testFilterReturnOrderStocking()
    {
        $warehouseEntryOrder1 = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $warehouseEntryOrder1->state = WarehouseEntry::STATE_DRAFT;
        $warehouseEntryOrder1->save();

        // 普通查询看下效果
        $url = '/home/warehouse-entries';
        $user = User::query()->where('id', 80000)->first();

        $response = $this->signIn($user)->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 数据能够正常地查找出来
        $this->assertEquals(1, $content['data']['total']);
        // 看下数据状态
        $this->assertEquals(WarehouseEntry::STATE_DRAFT, $content['data']['data'][0]['show_state']);

        // 接下来加入参数筛选，筛选一个清点中的单，看看返回结果
        $query = [
            'state' => WarehouseEntry::SHOW_STATE_STOCKING,
        ];
        $response = $this->signIn($user)->get($url . '?' . http_build_query($query));
        $response->assertOk();

        $content = json_decode($response->content(), true);
        // 这个时候查询 出来0个数据是正常的
        $this->assertEquals(0, $content['data']['total']);
        // 接下来构建一个有清点状态的订单，看看能否查询的到。
        $entryOrder2 = factory(WarehouseEntry::class)->create([
            'state' => WarehouseEntry::STATE_CONFIRMED,
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);

        $stockTake2 = factory(WarehouseEntriesStocktake::class)->create([
           'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
           'source_id' => $entryOrder2->id,
           'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        // 手动修改一些属性
        $entryOrder2->state = WarehouseEntry::STATE_CONFIRMED;
        $entryOrder2->save();
        $stockTake2->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake2->save();

        // 这个时候加上状态筛选,看能否查询到以清点的订单
        $response = $this->signIn($user)->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        // 首先现在查出来的这一单肯定是刚才构造出来的这一单
        $this->assertEquals(1, $data['total']);
        $count = collect($data['data'])->filter(function ($row) use ($entryOrder2) {
            return $row['id'] == $entryOrder2->id;
        })->count();
        $this->assertEquals(1, $count);

        // 查看返回回来的状态
        $this->assertEquals(WarehouseEntry::SHOW_STATE_STOCKING, $data['data'][0]['show_state']);

        // 测试查询 已删除的订单
        $entryOrder3 = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $entryOrder3->deleted_at = now();
        $entryOrder3->save();

        // 查询已删除的订单
        $query = [
            'state' => WarehouseEntry::SHOW_STATE_DELETED,
        ];
        $response = $this->signIn($user)->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(WarehouseEntry::SHOW_STATE_DELETED, $data['data'][0]['show_state']);
    }
}
