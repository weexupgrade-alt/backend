<?php

namespace Tests\Http\Controllers\Home;

use App\BulkWarehouseStorage;
use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Foundation\Testing\WithFaker;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

/**
 *
 */
class CommoditiesControllerTest extends FeatureTestCase
{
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
     * @test
     * @group feature/unit-demo
     * 商品创建保存成功
     * @return void
     */
    public function testSuccessCommoditiesStore()
    {
        $params = [
            //"id"=>$this->faker->numerify('##'),
            "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
            'declareEnglishName' => $this->faker->realText(20),
            'declareChineseName' => $this->faker->realText(20),
            'declareValue' => $this->faker->numerify('##'),
            'weight' => $this->faker->numerify('##'),
            'length' => $this->faker->numerify('##'),
            'height' => $this->faker->numerify('###'),
            'width' => $this->faker->numerify('####'),
            'category_id' => $this->faker->numerify('##'),
        ];
        $response = $this->signIn($this->user)->postJson("home/commodities", $params);
        $response->assertStatus(200)->assertJson(['code' => 200]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * SKU编码规则 商品创建失败
     * @return void
     */
    public function testFailSkuErrorCommoditiesStore()
    {
        $skuRules = [
            $this->faker->realText(),                             //文本200长度
        ];
        foreach ($skuRules as $skuVal) {
            $params = [
                "id" => $this->faker->numerify('##'),
                "SKU" => $skuVal,
                'declareEnglishName' => $this->faker->realText(20),
                'declareChineseName' => $this->faker->realText(20),
                'declareValue' => $this->faker->randomNumber(),
                'weight' => $this->faker->numerify('##'),
                'length' => $this->faker->numerify('##'),
                'height' => $this->faker->numerify('###'),
                'width' => $this->faker->numerify('####'),
                'category_id' => $this->faker->numerify('##'),
            ];
            $response = $this->signIn($this->user)->postJson("home/commodities", $params);
            $response->assertStatus(400)->assertJson(['code' => 400]);
        }
    }

    /**
     * note: 这个单元测试是想验证，如果一个小转大需要从多个批次中扣除，会生成多条出入库日志记录
     * 每条出入库日志记录都有一个 request_id
     * 但是现在小转大不是立即完成的，如果仍然需要验证，这里需要重写
     */
    public function testEveryInventoryLogHasRequestId()
    {
        $bulkContainers = factory(BulkWarehouseStorage::class, 50)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);

        $this->mockMessageServer();
        $this->mockDispatch([], $bulkContainers->toArray());

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
        ]);
        factory(WarehousesStorageCommodity::class, 2)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $response = $this->signIn($this->user)->patchJson("home/commodities/{$commodity->id}/change-type", [
            'newBarCode' => $this->faker->numerify('##'),
            'count' => 2,
            'warehouseId' => 1,
        ]);
        $response->assertStatus(200);
        // 断言生成的2条出入库日志都有request_id
        $logs = WarehouseInventoryLog::query()->where('commodity_id', $commodity->id)->latest()->get();
        // 断言至少有2条日志
        $this->assertGreaterThanOrEqual(2, $logs->count());
        // 断言第一条和第二条，request_id相同
        $this->assertEquals($logs[0]->request_id, $logs[1]->request_id);
    }
}
