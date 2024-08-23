<?php

namespace Tests\Api\Temu;

use App\Jobs\Temu\WarehouseStockApplyChangeStatus;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryEntryItems;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\WarehouseEntry;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class WarehouseEntriesControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $temuMap;
    private $userId;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $this->userId = $temuMap->user_id;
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
            "cwAccessToken" => $this->temuMap->cw_access_token,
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
        ];
        $entryData['skuList'][] = [
            'cwSkuCode' => Arr::get($this->temuMap->skus, '0'),
            'qty' => $this->faker->numberBetween(1, 100),
        ];
        $entryData['sign'] = TemuTools::makeSign($entryData);
        $this->postJson(route('temu.warehouse-entries.store'), $entryData)
        ->assertStatus(200)
        ->assertJsonFragment(['success' => true])
        ->assertSee($applySn);
        //  断言已创建抽象层数据
        $this->assertNotNull(TemuQueryEntries::where('stock_apply_sn', $applySn)->first());
    }
    /**
     * @group Temu
     * 测试重复创建入库单成功
     */
    public function testReCreateTemuQueryEntrySuccess()
    {
        Queue::fake();
        $temuItem = factory(TemuQueryEntryItems::class)->create();
        $temuEntry = $temuItem->entry;
        $temuEntry->runEvent('accept');
        $entryData = [
            'stockApplySn' => $temuEntry->stock_apply_sn,
            "cwAccessToken" => $this->temuMap->cw_access_token,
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
        ];
        $entryData['sign'] = TemuTools::makeSign($entryData);
        $this->postJson(route('temu.warehouse-entries.store'), $entryData)
        ->assertStatus(200)
        ->assertJsonFragment(['success' => true])
        ->assertSee($temuEntry->stock_apply_sn);

        // 断言未重复创建逻辑层
        $this->assertEquals(1, TemuQueryEntries::count());
    }
    /**
     * @group Temu
     * 测试创建入库单失败 - 参数错误
     */
    public function testCreateTemuQueryEntryFail()
    {
        $applySn = $this->faker->numerify('sn#####');
        $entryData = [
            'stockApplySn' => $applySn,
            "cwAccessToken" => $this->temuMap->cw_access_token,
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
        ];
        $entryData['sign'] = TemuTools::makeSign($entryData);
        $this->postJson(route('temu.warehouse-entries.store'), $entryData)
        ->assertStatus(200)
        ->assertJsonFragment(['success' => false]);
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
        Queue::assertPushedOn('temu:warehouseStockApplyChangeStatus', WarehouseStockApplyChangeStatus::class);
    }
}
