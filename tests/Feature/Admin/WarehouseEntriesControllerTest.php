<?php

namespace Tests\Feature\Admin;

use App\User;
use App\Commodity;
use App\CommodityPlan;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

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
     */
    public function testSearchWarehouseFirstEntrySuccess()
    {
        $Commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);
        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'user_id' => $Commodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => WarehouseEntry::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $warehouseEntryBox2 = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox2->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(WarehouseEntry::STATE_SHIPPING);
        $this->adminSignIn()->get(
            route('admin.warehouse-entries.search', [
                'id' => $warehouseEntry->entryId,
            ])
        )->assertStatus(200)
        ->assertJsonFragment(['isFirstEntry' => true]);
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
        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'user_id' => $Commodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => WarehouseEntry::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(WarehouseEntry::STATE_SHIPPING);
        $this->adminSignIn()->get(
            route('admin.warehouse-entries.search', [
                'id' => $warehouseEntry->entryId . '.' . $warehouseEntryBox->boxId,
            ])
        )->assertStatus(200)
        ->assertJsonFragment(['isFirstEntry' => true]);
    }

    /**
     * 测试头程上架查询头程信息 - 条码已修改
     */
    public function testSearchWarehouseFirstEntryBarCodeChangedSuccess()
    {
        $Commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 创建一个合并计划
        $plan = factory(CommodityPlan::class)->create([
            'plan_type' => 'merge',
            'user_id' => $Commodity->user_id,
            'from_commodity_id' => $Commodity->id,
            'state' => 'processed',
        ]);

        $warehouseEntry = factory(WarehouseEntry::class)->create([
            'user_id' => $Commodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => WarehouseEntry::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $warehouseEntryBox2 = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $Commodity->id,
            'box_id' => $warehouseEntryBox2->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(WarehouseEntry::STATE_SHIPPING);
        $response = $this->adminSignIn()->get(
            route('admin.warehouse-entries.search', [
                'id' => $warehouseEntry->entryId,
            ])
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(['isFirstEntry' => true]);

        $response->assertSee($plan->from_barCode);
        $response->assertSee($plan->from_SKU);
        $response->assertSee('old_barCode');
        $response->assertSee('old_SKU');
    }
}
