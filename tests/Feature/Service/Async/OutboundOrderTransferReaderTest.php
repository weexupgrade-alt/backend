<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderBillToThirdReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderTransferReader;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use App\Exceptions\LogicException;

class OutboundOrderTransferReaderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected int $userId;

    protected $reader;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->reader = new OutboundOrderTransferReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入批量中转成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrderTransferExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建个产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity3 = factory(Commodity::class)->create(['user_id' => $this->userId]);

        $data = [
            'warehouse_id' => $warehouse->code,
            'shipto|company_name' => $this->faker->company,
            'warehouse_code' => $warehouse->code,
            'third_part_order_id' => null,
            'shipto|street1' => $this->faker->streetAddress,
            'shipto|street2' => $this->faker->streetAddress,
            'shipto|country' => 'US',
            'shipto|state' => 'TX',
            'shipto|city' => 'Tenaha',
            'shipto|postal_code' => '75974',
            'reference_1' => '1111111',
            'barCode' => $commodity->barCode,
            'count' => 3,
            'newBarCodes' => 'rem-new_1*2,rem_new_2*1',
            'identifier' => 2,
            'commodities' => [
                [
                    'barCode' => $commodity->barCode,
                    'count' => 3,
                    'newBarCodes' => 'rem-new_1*2,rem_new_2*1'
                ],
                [
                    'barCode' => $commodity2->barCode,
                    'count' => 1,
                    'newBarCodes' => 'X0019FW1UN-new*1'
                ],
                [
                    'barCode' => $commodity3->barCode,
                    'count' => 1,
                    'newBarCodes' => 'HOGA0856-new*1'
                ]
            ]
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 断言数据库中有数据
        $backendTaskRes = BackendTask::query()->where('id', $createBackendTask['id'])->first();
        $this->assertNotNull($backendTaskRes);
        // 断言状态
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTaskRes->status);
        // 断言数据
        $outboundOrder = OutboundOrder::query()->where('user_id', $this->userId)->first();
        $this->assertNotNull($outboundOrder);
        $this->assertEquals($warehouse->id, $outboundOrder->warehouse_id);
        $this->assertEquals(BulkOutboundOrder::TYPE_TRANSFER, $outboundOrder->order_type);
        $this->assertEquals($this->userId, $outboundOrder->user_id);
        // 断言发货单
        $outboundOrderDelivery = OutboundOrderDelivery::query()->latest()->first();
        $this->assertNotNull($outboundOrderDelivery);
        $this->assertEquals($warehouse->code, $outboundOrderDelivery->warehouse_code);
        $this->assertEquals('1111111', $outboundOrderDelivery->reference_1);
        $this->assertNull($outboundOrderDelivery->third_part_order_id);
    }

    /**
     * 测试导入批量中转失败场景 - 仓库代码为「" . $orderData['warehouse_id'] . "」的仓库不存在, 请检查后重新上传
     * @group v2excel
     */
    public function testFailWarehouseNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrderTransferExcelReader::class,
            '',
            ['2']
        );

        $data = [
            'warehouse_id' => 'not_exist',
            'shipto|company_name' => $this->faker->company,
            'warehouse_code' => 'not_exist',
            'third_part_order_id' => null,
            'shipto|street1' => $this->faker->streetAddress,
            'shipto|street2' => $this->faker->streetAddress,
            'shipto|country' => 'US',
            'shipto|state' => 'TX',
            'shipto|city' => 'Tenaha',
            'shipto|postal_code' => '75974',
            'reference_1' => '1111111',
            'barCode' => 'not_exist',
            'count' => 3,
            'newBarCodes' => 'rem-new_1*2,rem_new_2*1',
            'identifier' => 2,
            'commodities' => [
                [
                    'barCode' => 'not_exist',
                    'count' => 3,
                    'newBarCodes' => 'rem-new_1*2,rem_new_2*1'
                ]
            ]
        ];

        // 异步导入插入数据库方法
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("仓库代码为「" . $data['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入批量中转失败场景 - 条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传
     * @group v2excel
     */
    public function testFailCommodityNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrderTransferExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        $data = [
            'warehouse_id' => $warehouse->code,
            'shipto|company_name' => $this->faker->company,
            'warehouse_code' => $warehouse->code,
            'third_part_order_id' => null,
            'shipto|street1' => $this->faker->streetAddress,
            'shipto|street2' => $this->faker->streetAddress,
            'shipto|country' => 'US',
            'shipto|state' => 'TX',
            'shipto|city' => 'Tenaha',
            'shipto|postal_code' => '75974',
            'reference_1' => '1111111',
            'barCode' => 'not_exist',
            'count' => 3,
            'newBarCodes' => 'rem-new_1*2,rem_new_2*1',
            'identifier' => 2,
            'commodities' => [
                [
                    'barCode' => 'not_exist',
                    'count' => 3,
                    'newBarCodes' => 'rem-new_1*2,rem_new_2*1'
                ]
            ]
        ];

        // 异步导入插入数据库方法
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("条码为「" . $data['barCode'] . "」的产品不存在, 请检查后重新上传");
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
