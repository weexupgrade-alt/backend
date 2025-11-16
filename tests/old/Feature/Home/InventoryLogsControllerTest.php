<?php

namespace Tests\Feature\Home;

use App\BackendTask;
use App\Commodity;
use App\InventoryLog;
use App\Models\Async\ExportOrder;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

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
            'barCode' => 'BARCODE001',
            'state' => 'enabled',
        ]);

        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'testSku',
            'state' => 'enabled',
        ]);

        $log1 = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity1->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'testSku2',
            'state' => 'enabled',
        ]);

        $log2 = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity2->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $response = $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
                'multiSkuOrBarCode' => 'BARCODE001,testSku,testSku2',
            ]));

        $content = json_decode($response->content(), true);
        $result = $content['data']['data'];
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_DEFAULT, $result[0]['container_type']);
        $response->assertSee($log->id);
        $response->assertSee($log1->id);
        $response->assertSee($log2->id);
    }

    /**
     * 小包出入库日志 - 导出 - 成功
     * @test
     * @group Feature/Home
     * @group ExcelExport
     */
    public function testInventoryLogExportSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE001',
            'state' => 'enabled',
        ]);

        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $params = [
            'exportExcel' => true,
        ];

        $response = $this->signIn($this->user)->get(
            route('home.inventory-logs.index', $params)
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);

        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $log->id,
            'identifying' => 'AsyncTask',
            'UserId' => $this->user->id,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $log->id);
        // 获取导出订单信息 - 成功
        $response = $this->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => $this->user->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(1, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => $this->user->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }

    /**
     * 测试零星上架
     * @return void
     */
    public function testScatteredPutAwayAdd()
    {
        $log = factory(WarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $response = $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
                'changeMethod' => WarehouseInventoryLog::SCATTERED_PUT_AWAY_ADD
            ]));
        $response->assertOk();
        $response->assertSee($log->id);
    }

    /**
     * 测试零星下架
     * @return void
     */
    public function testScatteredPutAwaySub()
    {
        $log = factory(WarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            'deduce_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $response = $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
                'changeMethod' => WarehouseInventoryLog::SCATTERED_PUT_AWAY_SUB
            ]));
        $response->assertOk();
        $response->assertSee($log->id);
    }

    /**
     * 测试SF 出入库日志 SKU 可以模糊查询
     * @group SfExpress
     */
    public function testSfInventoryLogSkuFuzzyQuery()
    {
        config(['sf_express.test.user_id' => 80000]);
        // 主要为了确保，切换新表，也能正常读取数据
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SF-BARCODE001',
            'state' => 'enabled',
        ]);

        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);
        $response = $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
                'multiSkuOrBarCode' => 'SF',
            ]));
        $response->assertSee($log->id);
    }
}
