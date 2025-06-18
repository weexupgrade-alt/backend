<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\ReturnPlanEntry;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnPlanEntryReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class ReturnPlanEntryReaderTest extends FeatureTestCase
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
        $this->reader = new ReturnPlanEntryReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入退仓成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            ReturnPlanEntryExcelReader::class,
            '',
            ['6']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $commodity2 = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'    => $warehouse->id,
            'is_truck'        => true,
            'is_check_repair' => false,
            'remark'          => 7890,
            'boxes_count'     => 2,
            'sender'          => '谭**',
            'address'         => 'Chicago***',
            'zipCode'         => 123456,
            'contact'         => '1869229****',
            'trackingNumber'  => 123456789,
            'barCode'         => $commodity->barCode,
            'count'           => 100,
            'identifier'      => '6',
            'commodities'     => [
                [
                    'trackingNumber' => 123456789,
                    'barCode'        => $commodity->barCode,
                    'count'          => 100,
                    'commodity_id'   => $commodity->id,
                ],
                [
                    'trackingNumber' => 123456789,
                    'barCode'        => $commodity2->barCode,
                    'count'          => 200,
                    'commodity_id'   => $commodity2->id,
                ],
            ],
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $resBackendTask = BackendTask::query()->where('id', $createBackendTask['id'])->first();
        $this->assertNotNull($resBackendTask);
        $this->assertEquals(500, $resBackendTask->status);
        // 查询退仓订单是否成功
        $resReturnOrder = ReturnPlanEntry::query()->latest()->first();
        $this->assertNotNull($resReturnOrder);
        $this->assertEquals($resReturnOrder->warehouse_id, $warehouse->id);
        $this->assertEquals($resReturnOrder->is_truck, $data['is_truck'] == '是');
        $this->assertEquals($resReturnOrder->is_check_repair, $data['is_check_repair'] == '是');
        $this->assertEquals($resReturnOrder->remark, $data['remark']);
        $this->assertEquals($resReturnOrder->boxes_count, $data['boxes_count']);
        // 查询退仓 item
        $resReturnOrderItem = $resReturnOrder->items;
        $this->assertNotNull($resReturnOrderItem);
        $this->assertEquals($resReturnOrderItem->count(), 2);
    }
}
// @codingStandardsIgnoreEnd
