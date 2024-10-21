<?php

namespace Tests\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\WarehouseStockApplyReceived;
use App\Models\Temu\TemuQueryEntries;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class WarehouseStockApplyReceivedTest extends FeatureTestCase
{
//    use WithFaker;
//    use RefreshDatabase;
//
//    private $user;
//    private $commodity;
//    private $temuMap;
//
//    public function setUp(): void
//    {
//        parent::setUp();
//        $this->mockUserPanel();
//        $this->seed(TestingSeeder::class);
//        $temuMap = factory(TemuSkuMap::class)->create();
//        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
//        $temuMap->save();
//        $this->temuMap = $temuMap;
//        $user = User::find($temuMap->user_id);
//        $user->email_verify = true;
//        $user->confirmed_clause = true;
//        $user->save();
//        $this->user = $user;
//        $sku = array_get($temuMap->skus, 0);
//        $this->commodity = Commodity::where('SKU', $sku)->first();
//    }
//    /**
//     * @group Temu
//     * 测试Temu监听入库单上架后推送上架数量 - 成功
//     */
//    public function testTemuListenWarehouseEntryChangeStateSuccess()
//    {
//        Queue::fake();
//        $entry = factory(WarehouseEntry::class)->create([
//            'user_id' => $this->user->id,
//            'warehouse_id' => 1
//        ]);
//        $container = factory(WarehousesStorage::class)->create([
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_RACK,
//            'container_type' => 'default',
//            'allow_type' => 'all',
//            'commodity_id' => null
//        ]);
//
//        $stocktake = factory(WarehouseEntriesStocktake::class)->create();
//        $stocktakeItem = factory(WarehouseEntriesStocktakeItem::class)->create([
//            'stocktake_id' => $stocktake->id,
//        ]);
//        $entry->state = WarehouseEntry::STATE_ON_SHELVES;
//        $entry->save();
//        $entry->runCharge([[[
//           'commodity_id' => $this->commodity->id,
//           'count' => 1,
//           'maxcount' => 1,
//           'storage_area' => $container->storage_area,
//           'container_id' => $container->container_id,
//           'stocktake_item_id' => $stocktakeItem->id
//        ]], $stocktake->id, false]);
//        Queue::assertPushedOn('temu:warehouse-stock-apply-received', WarehouseStockApplyReceived::class);
//    }
//    /**
//     * @group Temu
//     * 测试商品信息推送 - 成功
//     */
//    public function testWarehouseStockApplyReceivedSuccess()
//    {
//        $entry = factory(WarehouseEntry::class)->create(['user_id' => $this->user->id]);
//        factory(TemuQueryEntries::class)->create([
//            'user_id' => $this->user->id,
//            'entryable_id' => $entry->id,
//            'entryable_type' => WarehouseEntry::class
//        ]);
//        $instance = new FakeWarehouseStockApplyReceived($entry->toArray());
//        $instance->setTestFunc(function ($request, $logAppend, $pushType) {
//            $this->assertEquals(config('temu.common_uri.warehouse-stock-apply-received'), $pushType);
//            // 校验推送包含信息
//            $this->assertArrayHasKey('stockApplySn', $request);
//            $this->assertArrayHasKey('cwProviderCode', $request);
//            $this->assertArrayHasKey('cwProviderName', $request);
//            $this->assertArrayHasKey('cwWarehouseCode', $request);
//            $this->assertArrayHasKey('cwWarehouseName', $request);
//            $this->assertArrayHasKey('receiveTs', $request);
//            $this->assertArrayHasKey('remark', $request);
//            $this->assertArrayHasKey('skuList', $request);
//            // 公共参数
//            $this->assertArrayHasKey('type', $request);
//            $this->assertArrayHasKey('client_id', $request);
//            $this->assertArrayHasKey('target_client_id', $request);
//            $this->assertArrayHasKey('timestamp', $request);
//            $this->assertArrayHasKey('data_type', $request);
//            $this->assertArrayHasKey('sign', $request);
//        });
//        $instance->handle();
//    }
}
// @codingStandardsIgnoreStart
class FakeWarehouseStockApplyReceived extends WarehouseStockApplyReceived
{
//    private $testFunc;
//    /**
//     * 重写sendRequest方法，校验传参
//     */
//    public function sendRequest(array $request, array $logAppend, string $pushType): ?array
//    {
//        if(is_callable($this->testFunc)) {
//            return call_user_func($this->testFunc, $request, $logAppend, $pushType);
//        }
//    }
//    public function setTestFunc($func)
//    {
//        $this->testFunc = $func;
//    }
}
// @codingStandardsIgnoreEnd
