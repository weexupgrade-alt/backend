<?php

namespace Http\Controllers\Admin\ReturnOrdersController;

use App\ReturnOrder;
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
     * @group admin-filter-return-order-stocking-test
     * @return void
     */
    public function testFilterReturnOrderStocking()
    {
        $returnOrder1 = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnOrder1->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder1->save();

        // 普通查询看下效果
        $url = '/admin/return-orders';

        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 数据能够正常地查找出来
        $this->assertEquals(1, $content['data']['total']);
        // 看下数据状态
        $this->assertEquals(ReturnOrder::STATE_CONFIRMED, $content['data']['data'][0]['show_state']);

        // 接下来加入参数筛选，筛选一个清点中的单，看看返回结果
        $query = [
            'state' => ReturnOrder::SHOW_STATE_STOCKING,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();

        $content = json_decode($response->content(), true);
        // 这个时候查询 出来0个数据是正常的
        $this->assertEquals(0, $content['data']['total']);
        // 接下来构建一个有清点状态的订单，看看能否查询的到。
        $returnOrder2 = factory(ReturnOrder::class)->create([
            'state' => ReturnOrder::STATE_CONFIRMED,
            'warehouse_id' => 1,
        ]);

        $stockTake2 = factory(WarehouseEntriesStocktake::class)->create([
           'source' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_ORDER,
           'source_id' => $returnOrder2->id,
           'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        // 手动修改一些属性
        $returnOrder2->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder2->save();
        $stockTake2->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake2->save();

        // 进行一次 普通查询看看是否能查出来两单
        $response = $this->adminSignIn()->get($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        // 这个时候加上状态筛选,看能否查询到以清点的订单
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        // 首先现在查出来的这一单肯定是刚才构造出来的这一单
        $this->assertEquals(1, $data['total']);
        $count = collect($data['data'])->filter(function ($row) use ($returnOrder2) {
            return $row['id'] == $returnOrder2->id;
        })->count();

        $this->assertEquals(1, $count);

        // 查看返回回来的状态
        $this->assertEquals(ReturnOrder::SHOW_STATE_STOCKING, $data['data'][0]['show_state']);

        // 测试查询 已删除的订单
        $returnOrder3 = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnOrder3->deleted_at = now();
        $returnOrder3->save();

        // 查询已删除的订单
        $query = [
            'state' => ReturnOrder::SHOW_STATE_DELETED,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(ReturnOrder::SHOW_STATE_DELETED, $data['data'][0]['show_state']);
    }
}
