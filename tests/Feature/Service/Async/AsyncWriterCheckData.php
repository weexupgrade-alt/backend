<?php

namespace Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Service\Async\CommodityExcelReaderTest;
use Tests\FeatureTestCase;

class AsyncWriterCheckData extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->signIn($userInfo);
        $this->app['redis']->flushdb();
    }
    /**
     * 测试导入产品获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData()
    {

        $reader = new CommodityReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        factory(Commodity::class)->create(['user_id' => $this->userId]);
        factory(Commodity::class)->create(['user_id' => $this->userId]);

        $response = $this->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => CommodityExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'SKUs' => ['SKU123', 'SKU456'],
                    'barCodes' => ['BAR123', 'BAR456'],
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        // 存在字段 skus 和 barCodes hash
        $responseData = $response->json();
        $this->assertArrayHasKey('skus', $responseData);
        $this->assertArrayHasKey('barCodes', $responseData);
        $this->assertArrayHasKey('hash', $responseData);
    }
}
