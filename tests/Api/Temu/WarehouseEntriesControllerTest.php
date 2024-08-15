<?php

namespace Tests\Api\Temu;

use App\Commodity;
use App\Jobs\Temu\WarehouseStockApplyChangeStatus;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryEntryItems;
use App\WarehouseEntry;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class WarehouseEntriesControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $userId;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->userId = 80000;
    }

    /**
     * @group Temu
     * 测试创建入库单成功
     */
    public function testCreateTemuQueryEntrySuccess()
    {
        Queue::fake();
        $applySn = $this->faker->numerify('sn#####');
        $entryData = [
            'stockApplySn' => $applySn,
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            'platform' => 'Temu',
            'cwWarehouseCode' => 'IL1',
            'cwWarehouseName' => 'IL1',
            'expectFinishTs' => Carbon::now()->timestamp,
            'requirePickUpService' => false,
            'pickUpAddress' => '',
            "interface_type" => "bg.certified.warehouse.create.stock.apply",
            "source_app_key" => "source_app_key",
            "target_app_key" => "target_app_key",
            "scene_id" => 1234,
            "sign" => "ssss",
        ];
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $entryData['skuList'][] = [
            'cwSkuCode' => $commodity->SKU,
            'qty' => $this->faker->numberBetween(1, 100),
        ];
        $this->postJson(route('temu.warehouse-entries.store'), $entryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($applySn);
    }
    /**
     * @group Temu
     * 测试Temu创建并关联入库单成功
     */
    public function testCreateTemuQueryEntryStoreWarehouseEntrySuccess()
    {
        Queue::fake();
        $temuItem = factory(TemuQueryEntryItems::class)->create();
        $temuEntry = $temuItem->entry;
        $temuEntry->runEvent('accept');
        $this->assertEquals(TemuQueryEntries::STATE_ACCEPTED, $temuEntry->refresh()->currentState());
        // 关联小包头程入库单
        $warehouseEntryId = $temuEntry->entry->id;
        $warehouseEntry = WarehouseEntry::find($temuEntry->entryable_id);
        // 数据验证
        $this->assertEquals($warehouseEntryId, $warehouseEntry->id);
        $this->assertEquals($temuItem->qty, $warehouseEntry->item_count);
        $this->assertEquals(1, $warehouseEntry->boxes()->count());
        $this->assertEquals(1, $warehouseEntry->items()->count());
    }
    /**
     * @group Temu
     * 测试Temu监听入库单状态变更成功
     */
    public function testTemuListenWarehouseEntryChangeStateSuccess()
    {
        Queue::fake();
        $temuItem = factory(TemuQueryEntryItems::class)->create();
        $temuEntry = $temuItem->entry;
        $temuEntry->runEvent('accept');
        $this->assertEquals(TemuQueryEntries::STATE_ACCEPTED, $temuEntry->refresh()->currentState());
        // 关联小包头程入库单
        $warehouseEntry = $temuEntry->entry;
        $this->assertEquals(WarehouseEntry::STATE_DRAFT, $warehouseEntry->currentState());
        $warehouseEntry->runEvent('confirm');
        $this->assertEquals(WarehouseEntry::STATE_CONFIRMED, $warehouseEntry->refresh()->currentState());
        Queue::assertPushedOn('temu:warehouse-stock-apply-change-status', WarehouseStockApplyChangeStatus::class);
    }
}
