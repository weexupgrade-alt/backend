<?php

namespace Tests\Feature\Service\Async;

use App\Services\ExcelReader\CommodityReader;
use App\Services\ExcelReader\ExcelReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Tests\FeatureTestCase;

class ExcelReaderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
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
}
