<?php

namespace Tests\Feature\Home;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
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
//    public function testSuccessCommoditiesStoreFilter()
//    {
//        $params = [
//            //"id"=>$this->faker->numerify('##'),
//            "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
//            "declareChineseName" => "测\n试!@#",
//            "declareEnglishName" => "ce\nshi!@#",
//            'declareValue' => $this->faker->numerify('##'),
//            'weight' => $this->faker->numberBetween(1, 100),
//            'length' => $this->faker->numberBetween(1, 100),
//            'height' => $this->faker->numberBetween(1, 1000),
//            'width' => $this->faker->numberBetween(1, 1000),
//            'category_id' => $this->faker->numberBetween(1, 100),
//        ];
//        $response = $this->signIn($this->user)->postJson("/home/commodities", $params);
//        $response->assertStatus(200);
//        $warehouseFirst = Commodity::latest()->first();
//        $this->assertEquals('测试', $warehouseFirst->declareChineseName);
//        $this->assertEquals('ceshi', $warehouseFirst->declareEnglishName);
//
//        //测试修改
//        $params['declareChineseName'] = "测\n试2!@#";
//        $params['declareEnglishName'] = "ce\nshi2!@#";
//        $response = $this->signIn($this->user)->putJson("/home/commodities/" . $warehouseFirst['id'], $params);
//        $response->assertStatus(200);
//        $warehouseFirst = Commodity::latest()->first();
//        $this->assertEquals('测试2', $warehouseFirst->declareChineseName);
//        $this->assertEquals('ceshi2', $warehouseFirst->declareEnglishName);
//
//        $bulk_params = [
//            'state' => 'enabled',
//            'hasBattery' => false,
//            'SKU' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
//            'category_id' => 3,
//            'declareChineseName' => "测\n试!@#",
//            'declareEnglishName' => "ce\nshi!@#",
//            'description' => $this->faker->numberBetween(1, 100),
//            'declareValue' => $this->faker->numberBetween(1, 100),
//            'weight' => $this->faker->numberBetween(1, 100),
//            'length' => $this->faker->numberBetween(1, 100),
//            'width' => $this->faker->numberBetween(1, 100),
//            'height' => $this->faker->numberBetween(1, 100),
//            'platformSKU' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
//            'barCode' => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/') . 'DZ',
//            'provenance' => 'cn',
//        ];
//
//        $response = $this->signIn($this->user)->postJson("bulk-service/commodities", $bulk_params);
//        $response->assertStatus(200);
//        $warehouseFirst = Commodity::latest()->first();
//        $this->assertEquals('测试', $warehouseFirst->declareChineseName);
//        $this->assertEquals('ceshi', $warehouseFirst->declareEnglishName);
//
//        //测试大宗修改
//        $bulk_params['declareChineseName'] = "测\n试2!@#";
//        $bulk_params['declareEnglishName'] = "ce\nshi2!@#";
//        $response = $this->signIn($this->user)
//            ->putJson("bulk-service/commodities/" . $warehouseFirst['id'], $bulk_params);
//        $response->assertStatus(200);
//        $warehouseFirst = Commodity::latest()->first();
//        $this->assertEquals('测试2', $warehouseFirst->declareChineseName);
//        $this->assertEquals('ceshi2', $warehouseFirst->declareEnglishName);
//    }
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
     * SKU编码规则 商品创建失败
     * @return void
     * @group v2excel
     */
    public function testSkuErrorCommoditiesBatchStore()
    {
        $header = [
            'SKU',
            '分类(必选)',
            '条码',
            '申报中文名称',
            '申报英文名称',
            '描述',
            '申报价值($)',
            '重量(g)',
            '长(cm)',
            '宽(cm)',
            '高(cm)',
            '海关编码',
            '是否带电池',
            '平台SKU',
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
            ['file' => new UploadedFile(
                $excel,
                'test.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // 显式指定 MIME 类型
                null,
                true // 测试模式下允许异常
            )]
        )->assertStatus(200);
    }

    /**
     * 测试上传空的产品表格
     * @return void
     * @group v2excel
     */
    public function testEmptyCommoditiesBatchStore()
    {
        $header = [
            'SKU',
            '分类(必选)',
            '申报中文名称',
            '申报英文名称',
            '描述',
            '申报价值($)',
            '重量(g)',
            '长(cm)',
            '宽(cm)',
            '高(cm)',
            '海关编码',
            '是否带电池',
            '平台SKU',
        ];
        $data = [
            $header,
        ];
        $excel = $this->makeExcel($header, $data);
        $this->signIn($this->user)->postJson(
            route('home.commodities.batch-store'),
            [
                'file' => new UploadedFile(
                    $excel,
                    'test.xlsx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // 显式指定 MIME 类型
                    null,
                    true
                )
            ]
        )
            ->assertStatus(422)
            //message 上传文件格式不正确，实际填写上传页为空，请检查
            ->assertJson(['message' => '上传文件格式不正确，实际填写上传页为空，请检查']);
    }

    /**
     * 测试上传数据 可以自动忽略中间空行
     * * @return void
     * * @group v2excel22
     */
    public function testEmptyCommoditiesBatchStore2()
    {
        $header = [
            'SKU',
            (string)__('commodities.category-required'),
            (string)__('commodities.barcode-import'),
            (string)__('commodities.cn_name')        ,
            (string)__('commodities.en_name')        ,
            (string)__('commodities.description')    ,
            (string)__('commodities.declare_value')  ,
            (string)__('commodities.weight')         ,
            (string)__('commodities.length')         ,
            (string)__('commodities.width')          ,
            (string)__('commodities.height')         ,
            (string)__('commodities.hts-code')       ,
            (string)__('commodities.has_battery')    ,
            (string)__('commodities.platform-sku')   ,
        ];
        $data = [
            $header,
            [
               [],
               [],
               ['test'],
               []
            ],
        ];
        $excel = $this->makeExcel($header, $data);
        $this->signIn($this->user)->postJson(
            route('home.commodities.batch-store'),
            [
                'file' => new UploadedFile(
                    $excel,
                    'test.xlsx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // 显式指定 MIME 类型
                    null,
                    true
                )
            ]
        )->assertStatus(200);
    }
}
