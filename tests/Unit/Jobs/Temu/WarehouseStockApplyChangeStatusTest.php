<?php

namespace Tests\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\WarehouseStockApplyChangeStatus;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryEntryItems;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class WarehouseStockApplyChangeStatusTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private $user;
    private $commodity;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $user = User::find($temuMap->user_id);
        $user->email_verify = true;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $sku = array_get($temuMap->skus, 0);
        $this->commodity = Commodity::where('SKU', $sku)->first();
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
        $this->assertEquals(TemuQueryEntries::STATE_ACCEPTED, $temuEntry->currentState());
        // 关联小包头程入库单
        $warehouseEntry = $temuEntry->entry;
        $this->assertEquals(WarehouseEntry::STATE_CONFIRMED, $warehouseEntry->refresh()->currentState());
        Queue::assertPushedOn('temu:warehouseStockApplyChangeStatus', WarehouseStockApplyChangeStatus::class);
    }
    /**
     * @group Temu
     * 测试Temu监听入库单状态在途 - 成功
     */
    public function testTemuListenWarehouseEntryChangeShippingSuccess()
    {
        Queue::fake();
        $entry = factory(WarehouseEntry::class)->create(['user_id' => $this->user->id]);
        $temuItem = factory(TemuQueryEntryItems::class)->create();
        $temuEntry = $temuItem->entry;
        $temuEntry->entryable_id = $entry->id;
        $temuEntry->entryable_type = WarehouseEntry::class;
        $temuEntry->state = TemuQueryEntries::STATE_ACCEPTED;
        $temuEntry->save();
        $entry->state = WarehouseEntry::STATE_CONFIRMED;
        $entry->save();
        $entry->runEvent('approved');
        $this->assertEquals(TemuQueryEntries::STATE_DOMESTIC_SHIPPED, $temuEntry->refresh()->currentState());
        Queue::assertPushedOn('temu:warehouseStockApplyChangeStatus', WarehouseStockApplyChangeStatus::class);
    }
    /**
     * @group Temu
     * 测试Temu监听入库单状态已预约 - 成功
     */
    public function testTemuListenWarehouseEntryChangeReserveSuccess()
    {
        Queue::fake();
        $entry = factory(WarehouseEntry::class)->create(['user_id' => $this->user->id]);
        $temuItem = factory(TemuQueryEntryItems::class)->create();
        $temuEntry = $temuItem->entry;
        $temuEntry->entryable_id = $entry->id;
        $temuEntry->entryable_type = WarehouseEntry::class;
        $temuEntry->state = TemuQueryEntries::STATE_DOMESTIC_SHIPPED;
        $temuEntry->save();
        $entry->state = WarehouseEntry::STATE_SHIPPING;
        $entry->save();
        $entry->runEvent('reserved');
        $this->assertEquals(TemuQueryEntries::STATE_WAREHOUSE_ARRIVED, $temuEntry->refresh()->currentState());
        Queue::assertPushedOn('temu:warehouseStockApplyChangeStatus', WarehouseStockApplyChangeStatus::class);
    }
    /**
     * @group Temu
     * 测试Temu监听入库单状态已上架 - 成功
     */
    public function testTemuListenWarehouseEntryChangeFinishSuccess()
    {
        Queue::fake();
        $entry = factory(WarehouseEntry::class)->create(['user_id' => $this->user->id]);
        $temuItem = factory(TemuQueryEntryItems::class)->create();
        $temuEntry = $temuItem->entry;
        $temuEntry->entryable_id = $entry->id;
        $temuEntry->entryable_type = WarehouseEntry::class;
        $temuEntry->state = TemuQueryEntries::STATE_DOMESTIC_SHIPPED;
        $temuEntry->save();
        $entry->state = WarehouseEntry::STATE_SHIPPING;
        $entry->entry_type = WarehouseEntry::TYPE_EXPRESS;
        $entry->save();
        $entry->runEvent('finished');
        $this->assertEquals(TemuQueryEntries::STATE_FINISHED, $temuEntry->refresh()->currentState());
        Queue::assertPushedOn('temu:warehouseStockApplyChangeStatus', WarehouseStockApplyChangeStatus::class);
    }
    /**
     * @group Temu
     * 测试商品信息推送 - 成功
     */
    public function testWarehouseStockApplyChangeStatusSuccess()
    {
        $entry = factory(WarehouseEntry::class)->create(['user_id' => $this->user->id]);
        factory(TemuQueryEntries::class)->create([
            'user_id' => $this->user->id,
            'entryable_id' => $entry->id,
            'entryable_type' => WarehouseEntry::class
        ]);
        $instance = new FakeWarehouseStockApplyChangeStatus($entry->toArray(), WarehouseEntry::STATE_CONFIRMED, WarehouseEntry::STATE_SHIPPING);
        $instance->setTestFunc(function ($uri, $request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.warehouse-stock-apply-change-status'), $uri);
            $this->assertEquals('warehouse_stock_apply_change_status_push', $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('stockApplySn', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('status', $request);
            $this->assertArrayHasKey('containerNo', $request);
            $this->assertArrayHasKey('statusChangeTs', $request);
            $this->assertArrayHasKey('remark', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
        });
        $instance->handle();
    }
}
// @codingStandardsIgnoreStart
class FakeWarehouseStockApplyChangeStatus extends WarehouseStockApplyChangeStatus
{
    private $testFunc;
    /**
     * 重写sendRequest方法，校验传参
     */
    public function sendRequest(string $uri, array $request, array $logAppend, string $pushType):?array
    {
        if(is_callable($this->testFunc)){
            return call_user_func($this->testFunc, $uri, $request, $logAppend, $pushType);
        }
    }
    public function setTestFunc($func){
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd
