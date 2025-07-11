<?php

namespace Tests\Api\Temu;

use App\Commodity;
use App\InventoryLog;
use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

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

    /**
     * @group Temu
     * 测试库存查询成功
     */
    public function testGetInventoriesListSuccess()
    {
        $sku =  (string)array_get($this->temuMap->skus, 0);
        $queryData = [
            "cwSkuCodeList" => [$sku],
            "cwAccessToken" => $this->temuMap->cw_access_token,
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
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
     * 测试库存流水查询成功
     */
    public function testGetInventoryChangeListSuccess()
    {
        $sku =  (string)array_get($this->temuMap->skus, 0);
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
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwWarehouseCode" =>  $warehouse->code,
            "startTime" =>  Carbon::now()->subDay()->timestamp,
            "endTime" =>  Carbon::now()->timestamp,
            "pageNo" =>  1,
            "pageSize" =>  100,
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
}
