<?php

namespace Feature\Service\Async;

use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderBillToThirdReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderTransferReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnPlanEntryReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class AsyncWriterCheckDataTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $userInfo->can_use_check_repair = false;
        $userInfo->save();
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
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => CommodityExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'SKUs' => [$commodity->SKU, $commodity2->SKU],
                    'barCodes' => [$commodity->barCode, $commodity2->barCode],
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

    /**
     * 测试导入入库单获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData2()
    {

        $reader = new InboundOrderReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            InboundOrderExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => InboundOrderExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'skus' => [$commodity->SKU, $commodity2->SKU],
                    'warehouses' => [$warehouse->code],
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        // 存在字段 skus 和 barCodes hash
        $responseData = $response->json();
        $this->assertArrayHasKey('skus', $responseData);
        $this->assertArrayHasKey('warehouseList', $responseData);
    }

    /**
     * 测试导入一件代发获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData3()
    {

        $reader = new OutboundOrderReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            OutboundOrdersExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
            'code' => 'ZIPTO_HD_LTL'
        ]);
        // 生成一个渠道
        $warehouseShippingChannel = factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $warehouse->id, 'channel_key' => 'ZIPTO_HD_LTL']);
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => OutboundOrdersExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'skus' => [$commodity->SKU, $commodity2->SKU],
                    'warehouses' => [$warehouse->code],
                    'shippingChannelKeys' => [
                        [
                            'warehouse_id' => $warehouse->code,
                            'shipping_channel_key' => $warehouseShippingChannel->channel_key,
                        ],
                    ],
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        // 存在字段 skus 和 barCodes hash
        $responseData = $response->json();
        $this->assertArrayHasKey('skus', $responseData);
        $this->assertArrayHasKey('warehouseList', $responseData);
        $this->assertArrayHasKey('shippingChannelList', $responseData);
    }

    /**
     * 测试导入三方上传获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData4()
    {

        $reader = new OutboundOrderCustomerLabelReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            OutboundOrderCustomerLabelExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => OutboundOrderCustomerLabelExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'barCodes' => [$commodity->barCode, $commodity2->barCode],
                    'warehouses' => [$warehouse->code],
                    'trackingNos' => ['11111']
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        // 存在字段 skus 和 barCodes hash
        $responseData = $response->json();
        $this->assertArrayHasKey('barCodes', $responseData);
        $this->assertArrayHasKey('warehouseList', $responseData);
        $this->assertArrayHasKey('trackingList', $responseData);
    }

    /**
     * 测试导入三方直连获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData5()
    {

        $reader = new OutboundOrderBillToThirdReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            OutboundOrderBillToThirdExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => OutboundOrderBillToThirdExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'barCodes' => [$commodity->barCode, $commodity2->barCode],
                    'warehouses' => [$warehouse->code],
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        // 存在字段 skus 和 barCodes hash
        $responseData = $response->json();
        $this->assertArrayHasKey('barCodes', $responseData);
        $this->assertArrayHasKey('warehouseList', $responseData);
    }

    /**
     * 测试导入批量中转获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData6()
    {

        $reader = new OutboundOrderTransferReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            OutboundOrderTransferExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => OutboundOrderTransferExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'barCodes' => [$commodity->barCode, $commodity2->barCode],
                    'warehouses' => [$warehouse->code],
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        // 存在字段 skus 和 barCodes hash
        $responseData = $response->json();
        $this->assertArrayHasKey('barCodes', $responseData);
        $this->assertArrayHasKey('warehouseList', $responseData);
    }

    /**
     * 测试导入退件获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData7()
    {

        $reader = new ReturnOrderReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            ReturnOrderExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => ReturnOrderExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'skus' => [$commodity->SKU, $commodity2->SKU],
                    'warehouses' => [$warehouse->code],
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        $responseData = $response->json();
        $this->assertArrayHasKey('skus', $responseData);
        $this->assertArrayHasKey('warehouseList', $responseData);
    }

    /**
     * 测试导入退仓获取数据校验集合接口
     * @group v3213
     */
    public function testAsyncWriterCheckData8()
    {

        $reader = new ReturnPlanEntryReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            ReturnPlanEntryExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => ReturnPlanEntryExcelReader::TYPE,
                'identifying' => 'AsyncTask',
                'data' => [
                    'barCodes' => [$commodity->barCode, $commodity2->barCode],
                    'warehouses' => [$warehouse->code],
                ],
            ]
        );
        // 断言响应状态码为200
        $response->assertStatus(200);
        $responseData = $response->json();
        $this->assertArrayHasKey('barCodes', $responseData);
        $this->assertArrayHasKey('warehouseList', $responseData);
        $this->assertArrayHasKey('canUseCheckRepair', $responseData);
        $this->assertFalse($responseData['canUseCheckRepair']);
    }

    /**
     * 测试获取数据校验集合接口-异步导入任务异常请求
     * @group v3213
     */
    public function testAsyncWriterCheckData9()
    {

        $reader = new ReturnPlanEntryReader();
        // 创建异步任务
        $createBackendTask = $reader->pushProcess(
            ReturnPlanEntryExcelReader::class,
            '',
            ['2']
        );
        // 生成产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        // 生成仓库
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post(
            '/async-check-data',
            [
                'id' => $createBackendTask['id'],
                'user_id' => 80000,
                'type' => ReturnPlanEntryExcelReader::TYPE,
                'identifying' => 'AsyncTask1',
                'data' => [
                    'barCodes' => [$commodity->barCode, $commodity2->barCode],
                    'warehouses' => [$warehouse->code],
                ],
            ]
        );
        $response->assertStatus(422);
        $responseData = $response->json();
        $this->assertArrayHasKey('message', $responseData);
        $this->assertEquals('参数异常，请检查参数', $responseData['message']);
    }
}
// @codingStandardsIgnoreEnd
