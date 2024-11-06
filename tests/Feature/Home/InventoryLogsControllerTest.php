<?php

namespace Tests\Feature\Home;

use App\BackendTask;
use App\Commodity;
use App\Http\Controllers\Home\InventoryLogsController;
use App\InventoryLog;
use App\User;
use App\Warehouse;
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

        factory(WarehouseInventoryLog::class)->create([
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
                'changeMethod' => InventoryLogsController::SCATTERED_PUT_AWAY_ADD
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
                'changeMethod' => InventoryLogsController::SCATTERED_PUT_AWAY_SUB
            ]));
        $response->assertOk();
        $response->assertSee($log->id);
    }
}
