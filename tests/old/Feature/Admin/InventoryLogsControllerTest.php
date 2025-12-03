<?php

namespace Tests\Feature\Admin;

use App\Commodity;
use App\InventoryLog;
use App\User;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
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
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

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

        $container = WarehouseStorage::query()->find($log->container_id);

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
            'container_id' => $container->id,
        ]);

        $response =  $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => intval($container->container_id),
                'queryUserId' => $log->user_id,
                'multiSkuOrBarCode' => $commodity->barCode,
            ]));

        $response->assertSee($log->id);

        $response =  $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => intval($container->container_id),
                'queryUserId' => $log->user_id,
                'multiSkuOrBarCode' => $commodity->barCode . ',' . $commodity->SKU,
            ]));

        $response->assertSee($log->id);

        $response =  $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => $container->container_id,
                'queryUserId' => $log1->user_id,
                'multiSkuOrBarCode' => $commodity1->barCode . ',' . $commodity1->SKU,
            ]));

        $response->assertSee($log1->id);
    }

    /**
     * 测试大宗出入库日志列表
     * @group testBulkInventoryLog
     */
    public function testBulkInventoryLog()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'rem',
            'state' => 'enabled',
        ]);

        // 查询最新的储位
        $container = WarehouseStorage::query()->latest()->first();
        $container->created_at = now()->addDays(-1);
        $container->letter_container_id = 'J100';
        $container->save();

        // 主要为了确保，切换新表，也能正常读取数据
        $log = factory(WarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'deduce_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => $commodity->id,
            'container_id' => $container->id,
        ]);

        // 字母编号查询
        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => $container->letter_container_id,
                'queryType' => 'out',
            ]));
        $response->assertSee($log->id);
        $response->assertSee($log->human_change_method);

        // 数字编号查询
        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => $container->container_id,
            ]));
        $response->assertSee($log->id);

        // 断言是否返回拼接储位编号
        $response->assertSee($container->join_container_id);

        // 断言是否返回了新增的几个字段
        $response->assertSee('storage_area');
        $response->assertSee('remark');

        // 测试 container_id 为 json 的情况
        $log->container_id = json_encode([
            'a' => 1,
            'b' => 2,
            'c' => 3
        ]);
        $log->save();
        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id);

        // 测试 container_id 为 null 的情况
        $log->container_id = null;
        $log->save();
        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id);

        // 测试 container_id 为 空字符串的情况
        $log->container_id = '';
        $log->save();
        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id);

        // 测试 container_id 为包含字母的字符串的情况
        $log->container_id = 'A1,B3,C3';
        $log->save();
        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id);
    }

    /**
     * 测试各种 changeMethod 的日志
     * @return void
     */
    public function testAllChangeMethodsSuccess()
    {
        // 各个类型都来一遍
        $changeMethods = [
            InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
            InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
            InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE,
            InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
            InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR,
            InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'unknow-method'
        ];

        foreach ($changeMethods as $changeMethod) {
            $logWithMethod = factory(WarehouseInventoryLog::class)->create([
                'warehouse_id' => 1,
                'change_method' => $changeMethod,
                'add_quantity' => 1,
                'after_quantity' => 1,
                'commodity_id' => 1,
            ]);

            $response = $this->adminSignIn()
                ->get(route('admin.inventory-logs.index', [
                    'warehouseId' => 1,
                    'changeMthod' => $changeMethod,
                    'queryType' => 'in',
                ]));
            $response->assertOk();
            $response->assertSee($logWithMethod->id);
            $response->assertSee($logWithMethod->human_change_method);
        }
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

        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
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

        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'changeMethod' => WarehouseInventoryLog::SCATTERED_PUT_AWAY_SUB
            ]));
        $response->assertOk();
        $response->assertSee($log->id);
    }
}
