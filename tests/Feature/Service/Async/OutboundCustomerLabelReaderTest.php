<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundCustomerLabelReaderTest extends FeatureTestCase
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
        $this->reader = new OutboundOrderCustomerLabelReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入平台自提上传成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrderCustomerLabelExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            [
                'user_id' => $this->userId,
                'weight' => 1,
                'length' => 1,
                'width' => 1,
                'height' => 1
            ]
        );


        // 准备数据
        $data = [
            'tracking_no'          => $this->faker->randomNumber(8),
            'warehouse_id'         => $warehouse->id,
            'package_type'         => 'custom',
            'barCode'              => $commodity->barCode,
            'count'                => 1,
            'reference_1'          => $this->faker->randomNumber(8),
            'identifier'           => 2,
            'commodities'          => [
                [
                    'barCode' => $commodity->barCode,
                    'count'   => 1,
                    'commodity_id' => $commodity->id,
                ]
            ]
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $backendTask = BackendTask::query()->find($createBackendTask['id']);
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTask->status);
        // 查询数据库订单是否成功
        $order = OutboundOrder::query()->latest()->first();
        $this->assertEquals($warehouse->id, $order->warehouse_id);
        $this->assertEquals($this->userId, $order->user_id);
        $this->assertEquals(OutboundOrder::PACKAGE_TYPE_CUSTOM, $order->package_type);
        $this->assertEquals(BulkOutboundOrder::TYPE_CUSTOMER_LABEL, $order->order_type);
        // 查询数据库订单发货是否成功
        $this->assertEquals($data['reference_1'], $order->reference_1);
        // 查询数据库订单发货箱子是否成功
        $this->assertEquals($data['tracking_no'], $order->tracking_no);
        $this->assertEquals(OutboundOrder::PACKAGE_TYPE_CUSTOM, $order->package_type);
    }
}
// @codingStandardsIgnoreEnd
