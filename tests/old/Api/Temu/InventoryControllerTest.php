<?php

namespace Tests\old\Api\Temu;

use App\Commodity;
use App\CommodityWarehouse;
use App\InventoryLog;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Internal\Notify\Feishu;
use App\ShippingOrder;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

class InventoryControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $userId;
    private $temuMap;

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

    // @codingStandardsIgnoreStart
    public function tearDown(): void
    {
        \Mockery::close(); // 确保 Mockery 在测试结束后清理
        parent::tearDown();
    }

    /**
     * @group Temu
     * 测试库存查询成功
     */
    public function testGetInventoriesListSuccess()
    {
        $sku = (string)array_get($this->temuMap->skus, 0);
        $queryData = [
            "cwSkuCodeList" => [$sku],
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" => $this->temuMap->cw_custom_code,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.inventories.inventory-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $sku]);
    }

    /**
     * @group Temu
     * 缓存测试库存查询成功
     */
    public function testGetInventoriesListCacheSuccess()
    {
        $sku = (string)array_get($this->temuMap->skus, 0);
        $queryData = [
            "cwSkuCodeList" => [$sku],
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" => $this->temuMap->cw_custom_code,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => $this->userId,
                'SKU' => $sku,
            ],
        ]);
        //写入全局中心缓存
        $tKey = $keys[0];
        $commodity = Commodity::where('SKU', $sku)->first();
        $commodityWarehouse = CommodityWarehouse::query()
            ->where('commodity_id', $commodity->id)
            ->where('warehouse_id', 1)
            ->first();
        Redis::set($tKey, json_encode([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => $commodityWarehouse->sorting_count,
            'total_mounted_count' => $commodityWarehouse->total_mounted_count,
        ]));
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.inventories.inventory-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $sku]);
    }

    /**
     * @group Temu
     * 测试库存查询成功，缓存数据对不上，发飞书告警
     */
    public function testGetInventoriesListCacheFeishuSuccess()
    {
        $feiShuMock = \Mockery::mock(Feishu::class)->makePartial();
        $feiShuMock->shouldReceive('sendNotifyText')->withAnyArgs();
        $sku = (string)array_get($this->temuMap->skus, 0);
        $queryData = [
            "cwSkuCodeList" => [$sku],
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" => $this->temuMap->cw_custom_code,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => $this->userId,
                'SKU' => $sku,
            ],
        ]);
        //写入全局中心缓存
        $tKey = $keys[0];
        $commodity = Commodity::where('SKU', $sku)->first();
        $commodityWarehouse = CommodityWarehouse::query()
            ->where('commodity_id', $commodity->id)
            ->where('warehouse_id', 1)
            ->first();
        Redis::set($tKey, json_encode([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 99,
            'total_mounted_count' => $commodityWarehouse->total_mounted_count,
        ]));
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.inventories.inventory-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['cwSkuCode' => $sku]);
    }

    /**
     * @group Temu
     * 测试库存流水查询成功
     */
    public function testGetInventoryChangeListSuccess()
    {
        $sku = (string)array_get($this->temuMap->skus, 0);
        $warehouse = Warehouse::find(1);
        $commodity = Commodity::where('SKU', $sku)->first();
        $inventoryLog = factory(WarehouseInventoryLog::class)->create([
            'user_id' => $this->userId,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouse->id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'deduce_quantity' => 1,
            'remark' => '测试流水'
        ]);
        $queryData = [
            "cwSkuCode" => (string)$sku,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" => $this->temuMap->cw_custom_code,
            "cwWarehouseCode" => $warehouse->code,
            "startTime" => Carbon::now()->subDay()->timestamp,
            "endTime" => Carbon::now()->timestamp,
            "pageNo" => 1,
            "pageSize" => 100,
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.inventory.change-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($inventoryLog->id);
    }

    /**
     * @group Temu
     * 测试temu130库存流水查询成功
     */
    public function testGetTemuOrderInventoryChangeListSuccess()
    {
        $sku = (string)array_get($this->temuMap->skus, 0);
        $warehouse = Warehouse::find(1);
        $commodity = Commodity::where('SKU', $sku)->first();
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->userId]);
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->userId, 'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL]);
        // 关联 BulkOutboundOrder 和 TemuQueryCustomerLabelBatchOrderList
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $inventoryLog = factory(WarehouseInventoryLog::class)->create([
            'user_id'         => $this->userId,
            'commodity_id'    => $commodity->id,
            'warehouse_id'    => $warehouse->id,
            'change_method'   => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'deduce_quantity' => 1,
            'remark'          => '测试流水',
            'order_type'      => ShippingOrder::TYPE_CUSTOMER_LABEL,
            'order_id'        => $bulkOrder->id,
        ]);

        $queryData = [
            "cwSkuCode"       => (string)$sku,
            "cwAccessToken"   => $this->temuMap->cw_access_token,
            'platform'        => 'Temu',
            'cwProviderCode'  => $this->faker->word(),
            'cwProviderName'  => $this->faker->word(),
            "cwCustomCode"    => $this->temuMap->cw_custom_code,
            "cwWarehouseCode" => $warehouse->code,
            "startTime"       => Carbon::now()->subDay()->timestamp,
            "endTime"         => Carbon::now()->timestamp,
            "pageNo"          => 1,
            "pageSize"        => 100,
            'interface_type'  => $this->faker->word(),
            'source_app_key'  => $this->faker->word(),
            'target_app_key'  => $this->faker->word(),
            'scene_id'        => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this
            ->postJson(route('temu.inventory.change-list'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($inventoryLog->id)
            ->assertSee($bulkBatchOrderList->batch_order_no);
    }
}
// @codingStandardsIgnoreEnd

