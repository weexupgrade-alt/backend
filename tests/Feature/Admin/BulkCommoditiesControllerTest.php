<?php

namespace Tests\Feature\Admin;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ReturnPlanEntryError;
use App\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class BulkCommoditiesControllerTest extends FeatureTestCase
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
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
        ]);
    }

    /**
     * 测试大宗出入库日志列表
     */
    public function testBulkInventoryLog()
    {
        // 主要为了确保，切换新表，也能正常读取数据
        $log = factory(BulkWarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => 1,
        ]);

        // 查询最新的储位
        $container = BulkWarehouseStorage::query()->latest()->first();
        $container->created_at = now()->addDays(-1);
        $container->save();

        // 给日志再增加一个储位
        $container1 = factory(BulkWarehouseStorage::class)->create();

        $log->container_id = $log->container_id . ',' . $container1->id;
        $log->container = $log->container . ',' . $container1->container_id;
        $log->save();

        // 字母编号查询
        $response = $this->adminSignIn()
            ->get(route('admin.bulk-commodities.storage-records', [
                'warehouseId' => 1,
                'containerId' => $container->letter_container_id,
            ]));
        $response->assertSee($log->id);
        $response->assertSee($log->human_change_method);

        // 数字编号查询
        $response = $this->adminSignIn()
            ->get(route('admin.bulk-commodities.storage-records', [
                'warehouseId' => 1,
                'containerId' => $container->container_id,
            ]));
        $response->assertSee($log->id);

        // 断言是否返回拼接储位编号
        $response->assertSee($container->join_container_id . ',' . $container1->join_container_id);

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
            ->get(route('admin.bulk-commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);

        // 测试 container_id 为 null 的情况
        $log->container_id = null;
        $log->save();
        $response = $this->adminSignIn()
            ->get(route('admin.bulk-commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);

        // 测试 container_id 为 空字符串的情况
        $log->container_id = '';
        $log->save();
        $response = $this->adminSignIn()
            ->get(route('admin.bulk-commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);

        // 测试 container_id 为包含字母的字符串的情况
        $log->container_id = 'A1,B3,C3';
        $log->save();
        $response = $this->adminSignIn()
            ->get(route('admin.bulk-commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);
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
            $logWithMethod = factory(BulkWarehouseInventoryLog::class)->create([
                'warehouse_id' => 1,
                'change_method' => $changeMethod,
                'add_quantity' => 1,
                'after_quantity' => 1,
                'commodity_id' => 1,
            ]);

            $response = $this->adminSignIn()
                ->get(route('admin.bulk-commodities.storage-records', [
                    'warehouseId' => 1,
                ]));
            $response->assertOk();
            $response->assertSee($logWithMethod->id);
            $response->assertSee($logWithMethod->human_change_method);
        }
    }
}
