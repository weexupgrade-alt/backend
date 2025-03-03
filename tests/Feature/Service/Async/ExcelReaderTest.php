<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\FeatureTestCase;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\BackendTask\BackendTaskService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Mockery;

class ExcelReaderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected array $returnMap = [
        '仓库代码',
        '产品SKU',
        '数量',
        '发货地址1',
        '发货地址2',
        '发货地址3',
        '发货邮编',
        '发货人名称',
        '发货国家代码',
        '发货省州',
        '发货城市',
        '联系电话',
        '物流渠道',
    ];

    protected int $userId;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->signIn($userInfo);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/13
     * @return void
     * @throws \Exception
     * @throws \Throwable
     * @group v2excel
     * 测试公共导入excel校验方法
     */
    public function testVerifyAndUploadFile()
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
        // 创建一个excel对象
        $file = new UploadedFile(
            $excel,
            '产品批量导入模板-成功.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $reader = new CommodityReader();
        $response = $reader->pushAsyncTask($file);
        //$responses 数组
        $this->assertIsArray($response);
        //id 是有值的
        $this->assertArrayHasKey('id', $response);
        //查询backend_task表
        $this->assertDatabaseHas('backend_task', ['id' => $response['id']]);
    }

    /**
     * @return void
     * 上传一个空文件
     * @group v2excel
     */
    public function testEmptyFile()
    {
        $user = User::find(80000);
        $response = $this->signIn($user)->json('POST', '/home/commodities/batch-create', [
            'file' => null
        ]);
        $response->assertStatus(400);
        //断言返回的错误信息
        $resMessage = $response->json('message');
        $this->assertEquals('上传文件为空', $resMessage);
    }

    /**
     * 上传一个后缀名不是xlsx的文件
     * @group v2excel
     */
    public function testNotXlsxFile()
    {
        $user = User::find(80000);
        $response = $this->signIn($user)->json('POST', '/home/commodities/batch-create', [
            'file' => UploadedFile::fake()->create('test.txt', 100)
        ]);
        $response->assertStatus(422);
        //断言返回的错误信息
        $resMessage = $response->json('message');
        $this->assertEquals('上传文件格式不正确，请上传xlsx文件', $resMessage);
    }

    /**
     * 上传文件格式不正确，实际填写上传页不存在，请检查
     * @group v2excel
     */
    public function testSheetNotExist()
    {
        $user = User::find(80000);
        $response = $this->signIn($user)->json('POST', '/home/commodities/batch-create', [
            'file' => new UploadedFile(
                'tests/Unit/Services/ExcelReader/resources/不正确的页面.xlsx',
                '不正确的页面.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // 显式指定 MIME 类型
                null,
                true
            )
        ]);
        $response->assertStatus(422);
        //断言返回的错误信息
        $resMessage = $response->json('message');
        $this->assertEquals('上传文件格式不正确，实际填写上传页不存在，请检查', $resMessage);
    }

    /**
     * 上传文件格式不正确，实际填写上传页为空，请检查
     * @group v2excel
     */
    public function testSheetEmpty()
    {
        $user = User::find(80000);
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
            [],
        ];
        $excel = $this->makeExcel($header, $data);
        // 创建一个excel对象
        $file = new UploadedFile(
            $excel,
            '产品批量导入模板-成功.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $response = $this->signIn($user)->json('POST', '/home/commodities/batch-create', [
            'file' => $file
        ]);
        $response->assertStatus(422);
        //断言返回的错误信息
        $resMessage = $response->json('message');
        $this->assertEquals('上传文件格式不正确，实际填写上传页为空，请检查', $resMessage);
    }

    /**
     * 上传文件格式不正确，表头不匹配，请检查
     * @group v2excel
     */
    public function testHeaderNotMatch()
    {
        $user = User::find(80000);
        $header = [
            'SKU',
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
        $file = new UploadedFile(
            $excel,
            '产品批量导入模板-成功.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $response = $this->signIn($user)->json('POST', '/home/commodities/batch-create', [
            'file' => $file
        ]);
        $response->assertStatus(422);
        //断言返回的错误信息
        $resMessage = $response->json('message');
        $this->assertEquals('上传文件格式不正确，表头不匹配，请检查', $resMessage);
    }


    /**
     * 成功导入产品 - 创建一个异步任务
     * @group v2excel
     */
    public function testImportSuccess()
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
        // 创建一个excel对象
        $file = new UploadedFile(
            $excel,
            '产品批量导入模板-成功.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $user = User::find(80000);
        $response = $this->signIn($user)->json('POST', '/home/commodities/batch-create', [
            'file' => $file
        ]);
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '操作成功'
            ]
        );
        $responseArray = json_decode($response->content(), true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 成功退件订单导入 - 创建一个异步任务
     * @group v2excel
     */
    public function testReturnOrderImportSuccess()
    {
        $header = $this->returnMap;
        $data = [
            $header,
            [
                'WH001',
                $this->faker->numerify('####'),
                1,
                'street1',
                'street2',
                'street3',
                'postal_code',
                'contact_name',
                'country',
                'state',
                'city',
                'phone',
                'UPS_GRD',
            ],
        ];
        $excel = $this->makeExcel($header, $data);
        // 创建一个excel对象
        $file = new UploadedFile(
            $excel,
            '退件订单导入模板-成功.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $user = User::find(80000);
        $response = $this->signIn($user)->json('POST', '/home/return-orders/batch-create', [
            'file' => $file
        ]);
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '操作成功'
            ]
        );
        $responseArray = json_decode($response->content(), true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }
}
