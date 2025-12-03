<?php

namespace Tests\old\Feature\Home;

use App\BackendTask;
use App\Commodity;
use App\Models\Async\ExportOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\MockData;

// @codingStandardsIgnoreStart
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
            'declareEnglishName' => $this->faker->bothify(str_repeat('?#', 10)), // 共 20 字符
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
                'declareEnglishName' => $this->faker->bothify(str_repeat('?#', 10)), // 共 20 字符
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

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-23
     * @return void
     */
    public function testIndexExportExcelWithMultipleFilters()
    {
        $baseUrl = 'home.commodities.index';

        // 创建测试数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'TEST-SKU-2025',
        ]);

        // 测试多个过滤条件的导出
        $url = route($baseUrl, [
            'exportExcel' => 'true',
        ]);
        $response = $this->signIn($this->user)->get($url);
        $response->assertStatus(200);

        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        // 验证创建了后台任务
        $this->assertArrayHasKey('data', $responseArray);
        $this->assertArrayHasKey('id', $responseArray['data']);

        // 验证后台任务确实被创建
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);

        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $commodity1->id,
            'identifying' => 'AsyncTask',
            'UserId' => $this->user->id,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $commodity1->id);
        // 获取导出订单信息 - 成功
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => $this->user->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(1, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => $this->user->id
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }
}
// @codingStandardsIgnoreEnd
