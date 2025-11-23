<?php

namespace Tests\Feature\Admin;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class WarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试头程上架查询头程信息
     * @group testSearchWarehouseFirstEntrySuccess
     */
    public function testSearchWarehouseFirstEntrySuccess()
    {
        $Commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $Commodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => InboundOrder::TYPE_PARTLY
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $warehouseEntryBox2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox2->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(InboundOrder::STATE_SHIPPING);
        // 开启读写分离
        config()->set('database.master_slave_connection.request_get_enabled', true);
        //开启负载均衡
        config()->set('database.master_slave_connection.read_db_load_balancer.enabled', true);
        $this->adminSignIn()->get(
            route('admin.warehouse-entries.search', [
                'id' => $warehouseEntry->entryId,
            ])
        )->assertStatus(200)
        ->assertJsonFragment(['isFirstEntry' => true]);

        // 订单所属仓库与当前登录用户仓库不一致
        $warehouseEntry->warehouse_id = $warehouseEntry->warehouse_id + 1;
        $warehouseEntry->save();

        $response = $this->adminSignIn()->get(
            route('admin.warehouse-entries.search', [
                'id' => $warehouseEntry->entryId,
            ])
        );

        $response->assertStatus(422)
            ->assertExactJson([
                    'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);
    }

    /**
     * 测试大宗头程上架查询头程信息(boxId)
     */
    public function testSearchWarehouseFirstEntryBoxSuccess()
    {
        $Commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $Commodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => InboundOrder::TYPE_PARTLY,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(InboundOrder::STATE_SHIPPING);
        $this->adminSignIn()->get(
            route('admin.warehouse-entries.search', [
                'id' => $warehouseEntry->entryId . '.' . $warehouseEntryBox->boxId,
            ])
        )->assertStatus(200)
        ->assertJsonFragment(['isFirstEntry' => true]);
    }
}
// @codingStandardsIgnoreEnd
