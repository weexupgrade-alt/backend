<?php

namespace Tests\Feature\Home;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\Models\WarehouseStorageTask;
use App\StorageBox;
use App\StorageHistory;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Foundation\Testing\WithFaker;
use Database\Seeders\TestingSeeder;
use Illuminate\Http\UploadedFile;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;

/**
 *
 */
class CommoditiesControllerTest extends FeatureTestCase
{
    use WithFaker;
    use MockData;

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
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 1000),
            'width' => $this->faker->numberBetween(1, 1000),
            'category_id' => $this->faker->numberBetween(1, 100),
        ];
        $response = $this->signIn($this->user)->postJson("home/commodities", $params);
        $response->assertStatus(200)->assertJson(['code' => 200]);
    }
    /**
     * User: Yan
     * DateTime: 2024/7/25
     * @return void
     * @group testSuccessCommoditiesStoreFilter
     * 小包 大宗产品创建过滤测试
     */
    public function testSuccessCommoditiesStoreFilter()
    {
        $params = [
            //"id"=>$this->faker->numerify('##'),
            "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
            "declareChineseName" => "测\n试!@#",
            "declareEnglishName" => "ce\nshi!@#",
            'declareValue' => $this->faker->numerify('##'),
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 1000),
            'width' => $this->faker->numberBetween(1, 1000),
            'category_id' => $this->faker->numberBetween(1, 100),
        ];
        $response = $this->signIn($this->user)->postJson("/home/commodities", $params);
        $response->assertStatus(200);
        $warehouseFirst = Commodity::latest()->first();
        $this->assertEquals('测试', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi', $warehouseFirst->declareEnglishName);

        //测试修改
        $params['declareChineseName'] = "测\n试2!@#";
        $params['declareEnglishName'] = "ce\nshi2!@#";
        $response = $this->signIn($this->user)->putJson("/home/commodities/" . $warehouseFirst['id'], $params);
        $response->assertStatus(200);
        $warehouseFirst = Commodity::latest()->first();
        $this->assertEquals('测试2', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi2', $warehouseFirst->declareEnglishName);

        $bulk_params = [
            'state' => 'enabled',
            'hasBattery' => false,
            'SKU' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
            'category_id' => 3,
            'declareChineseName' => "测\n试!@#",
            'declareEnglishName' => "ce\nshi!@#",
            'description' => $this->faker->numberBetween(1, 100),
            'declareValue' => $this->faker->numberBetween(1, 100),
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'width' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 100),
            'platformSKU' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
            'barCode' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
            'provenance' => 'cn',
        ];

        $response = $this->signIn($this->user)->postJson("bulk-service/commodities", $bulk_params);
        $response->assertStatus(200);
        $warehouseFirst = BulkCommodity::latest()->first();
        $this->assertEquals('测试', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi', $warehouseFirst->declareEnglishName);

        //测试大宗修改
        $bulk_params['declareChineseName'] = "测\n试2!@#";
        $bulk_params['declareEnglishName'] = "ce\nshi2!@#";
        $response = $this->signIn($this->user)->putJson("bulk-service/commodities/" . $warehouseFirst['id'], $bulk_params);
        $response->assertStatus(200);
        $warehouseFirst = BulkCommodity::latest()->first();
        $this->assertEquals('测试2', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi2', $warehouseFirst->declareEnglishName);
    }
    /**
     * User: Yan
     * DateTime: 2024/7/25
     * @return void
     * @group testSuccessCommoditiesStoreFilter
     * 小包 大宗产品创建过滤测试
     */
    public function testSuccessCommoditiesStoreFilter()
    {
        $params = [
            //"id"=>$this->faker->numerify('##'),
            "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
            "declareChineseName" => "测\n试!@#",
            "declareEnglishName" => "ce\nshi!@#",
            'declareValue' => $this->faker->numerify('##'),
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 1000),
            'width' => $this->faker->numberBetween(1, 1000),
            'category_id' => $this->faker->numberBetween(1, 100),
        ];
        $response = $this->signIn($this->user)->postJson("/home/commodities", $params);
        $response->assertStatus(200);
        $warehouseFirst = Commodity::latest()->first();
        $this->assertEquals('测试', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi', $warehouseFirst->declareEnglishName);

        //测试修改
        $params['declareChineseName'] = "测\n试2!@#";
        $params['declareEnglishName'] = "ce\nshi2!@#";
        $response = $this->signIn($this->user)->putJson("/home/commodities/" . $warehouseFirst['id'], $params);
        $response->assertStatus(200);
        $warehouseFirst = Commodity::latest()->first();
        $this->assertEquals('测试2', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi2', $warehouseFirst->declareEnglishName);

        $bulk_params = [
            'state' => 'enabled',
            'hasBattery' => false,
            'SKU' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
            'category_id' => 3,
            'declareChineseName' => "测\n试!@#",
            'declareEnglishName' => "ce\nshi!@#",
            'description' => $this->faker->numberBetween(1, 100),
            'declareValue' => $this->faker->numberBetween(1, 100),
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'width' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 100),
            'platformSKU' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
            'barCode' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
            'provenance' => 'cn',
        ];

        $response = $this->signIn($this->user)->postJson("bulk-service/commodities", $bulk_params);
        $response->assertStatus(200);
        $warehouseFirst = BulkCommodity::latest()->first();
        $this->assertEquals('测试', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi', $warehouseFirst->declareEnglishName);

        //测试大宗修改
        $bulk_params['declareChineseName'] = "测\n试2!@#";
        $bulk_params['declareEnglishName'] = "ce\nshi2!@#";
        $response = $this->signIn($this->user)
            ->putJson("bulk-service/commodities/" . $warehouseFirst['id'], $bulk_params);
        $response->assertStatus(200);
        $warehouseFirst = BulkCommodity::latest()->first();
        $this->assertEquals('测试2', $warehouseFirst->declareChineseName);
        $this->assertEquals('ceshi2', $warehouseFirst->declareEnglishName);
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
            $this->faker->numerify('####'),                         //长度小于5
        ];
        foreach ($skuRules as $skuVal) {
            $params = [
                "id" => $this->faker->numerify('##'),
                "SKU" => $skuVal,
                'declareEnglishName' => $this->faker->realText(20),
                'declareChineseName' => $this->faker->realText(20),
                'declareValue' => $this->faker->randomNumber(),
                'weight' => $this->faker->numberBetween(1, 100),
                'length' => $this->faker->numberBetween(1, 100),
                'height' => $this->faker->numberBetween(1, 1000),
                'width' => $this->faker->numberBetween(1, 1000),
                'category_id' => $this->faker->numerify('##'),
            ];
            $response = $this->signIn($this->user)->postJson("home/commodities", $params);
            $response->assertStatus(400)->assertJson(['code' => 400]);
        }
    }

    /**
     * note: 这个单元测试是想验证,如果一个小转大需要从多个批次中扣除,会生成多条出入库日志记录
     * 每条出入库日志记录都有一个 request_id
     */
    public function testEveryInventoryLogHasRequestId()
    {
        factory(BulkWarehouseStorage::class, 50)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);

        $this->mockMessageServer();

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
        ]);
        factory(StorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(StorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehousesStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $container->id,
        ]);
        $batches = factory(WarehousesStorageCommodity::class, 2)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        // $batches 按照 put_on_at 排序
        $batches = $batches->sortBy('put_on_at');

        $container->take_batch_id = $batches->first()->id;
        $container->take_batch_time = $batches->first()->put_on_at;
        $container->save();

        $response = $this->signIn($this->user)->patchJson("home/commodities/{$commodity->id}/change-type", [
            'newBarCode' => $this->faker->numerify('#####'),
            'count' => 2,
            'warehouseId' => 1,
        ]);
        $response->assertStatus(200);

        $task = WarehouseStorageTask::latest()->first();
        $this->assertEquals('draft', $task->status);
    }
    /**
     * SKU编码规则 商品创建失败
     * @return void
     */
    public function testFailSkuErrorCommoditiesBatchStore()
    {
        $header = [
            'SKU' ,
            '分类(必选)' ,
            '申报中文名称' ,
            '申报英文名称' ,
            '描述' ,
            '申报价值($)' ,
            '重量(g)' ,
            '长(cm)' ,
            '宽(cm)' ,
            '高(cm)' ,
            '海关编码' ,
            '是否带电池' ,
            '平台SKU' ,
        ];
        $data = [
            $header,
            [
                $this->faker->numerify('####'),
                '其他',
                '中文名称',
                'englishName',
                'description',
                1,
                1,
                1,
                1,
                1,
                'hsCode',
                false,
                ''
            ],
        ];
        $excel = $this->makeExcel($header, $data);
        $this->signIn($this->user)->postJson(
            route('home.commodities.batch-store'),
            ['file' => new UploadedFile($excel, 'test.xlsx')]
        )
        ->assertStatus(422)
        ->assertSee('Line: 2 SKU \u7684\u6700\u5c0f\u957f\u5ea6\u4e3a 5 \u5b57\u7b26;'); // Line: 2 SKU 的最小长度为 5 字符;
    }

    /**
     * 测试上传空的产品表格
     * @return void
     */
    public function testEmptyCommoditiesBatchStore()
    {
        $header = [
            'SKU' ,
            '分类(必选)' ,
            '申报中文名称' ,
            '申报英文名称' ,
            '描述' ,
            '申报价值($)' ,
            '重量(g)' ,
            '长(cm)' ,
            '宽(cm)' ,
            '高(cm)' ,
            '海关编码' ,
            '是否带电池' ,
            '平台SKU' ,
        ];
        $data = [
            $header,
        ];
        $excel = $this->makeExcel($header, $data);
        $this->signIn($this->user)->postJson(
            route('home.commodities.batch-store'),
            ['file' => new UploadedFile($excel, 'test.xlsx')]
        )
        ->assertStatus(422)
        ->assertSee('\u6ca1\u627e\u5230\u4ea7\u54c1\u4fe1\u606f\uff0c\
        u8bf7\u68c0\u67e5\u540e\u91cd\u65b0\u63d0\u4ea4'); // 没找到产品信息，请检查后重新提交
    }
}
