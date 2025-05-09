<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class InboundReaderTest extends FeatureTestCase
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
        $this->reader = new InboundOrderReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入入库单成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            InboundOrderExcelReader::class,
            '',
            ['2']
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
            'trackingNumber'      => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->code,
            'is_official_shipper' => '是',
            'entry_type'          => '散卡',
            'remark'              => '备注',
            'SKU'                 => 3998318,
            'count'               => 50,
            'box_id'              => 'box1',
            'is_transport'        => false,
            'identifier'          => 2,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 50,
                    'box_id' => 'box1'
                ],
                [
                    'SKU'   => $commodity2->SKU,
                    'count' => 60,
                    'box_id' => 'box2'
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
        $inboundOrder = InboundOrder::query()
            ->where('trackingNumber', $data['trackingNumber'])
            ->latest()
            ->first();
        $this->assertNotNull($inboundOrder);
        $this->assertEquals($data['trackingNumber'], $inboundOrder->trackingNumber);
        $this->assertEquals($data['commodities'][0]['count'] + $data['commodities'][1]['count'], $inboundOrder->item_count);
        $this->assertEquals($data['is_transport'], $inboundOrder->is_transport);
        $this->assertEquals($data['remark'], $inboundOrder->remark);
        $this->assertEquals($inboundOrder->items->count(), 2);

        // 准备「整柜」数据
        $data = [
            'trackingNumber'      => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->code,
            'is_official_shipper' => '是',
            'entry_type'          => '整柜',
            'load_type'          => 'floor',
            'remark'              => '备注',
            'SKU'                 => 3998318,
            'count'               => 50,
            'box_id'              => 'box1',
            'is_transport'        => false,
            'identifier'          => 2,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 50,
                    'box_id' => 'box1'
                ],
                [
                    'SKU'   => $commodity2->SKU,
                    'count' => 60,
                    'box_id' => 'box2'
                ]
            ]
        ];

        // 异步导入插入数据库方法
        $this->reader = new InboundOrderReader();
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $backendTask = BackendTask::query()->find($createBackendTask['id']);
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTask->status);
        $inboundOrder = InboundOrder::query()
            ->where('trackingNumber', $data['trackingNumber'])
            ->latest()
            ->first();
        $this->assertNotNull($inboundOrder);
        $this->assertEquals(InboundOrder::TYPE_FULL, $inboundOrder->entry_type);
        $this->assertEquals(InboundOrder::LOAD_TYPE_FLOOR, $inboundOrder->load_type);
        $this->assertEquals($data['trackingNumber'], $inboundOrder->trackingNumber);
        $this->assertEquals($data['commodities'][0]['count'] + $data['commodities'][1]['count'], $inboundOrder->item_count);
        $this->assertEquals($data['is_transport'], $inboundOrder->is_transport);
        $this->assertEquals($data['remark'], $inboundOrder->remark);
        $this->assertEquals($inboundOrder->items->count(), 2);
    }

    /**
     * 测试导入入库单失败场景 - 仓库代码为「" . $data['warehouse_id'] . "」的仓库不存在, 请检查后重新上传
     * @group v2excel
     */
    public function testFailWarehouseNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            InboundOrderExcelReader::class,
            '',
            ['2']
        );

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'trackingNumber'      => $this->faker->randomNumber(8),
            'warehouse_id'        => 'not_exist',
            'is_official_shipper' => '是',
            'entry_type'          => '散卡',
            'remark'              => '备注',
            'SKU'                 => 3998318,
            'count'               => 50,
            'box_id'              => 'box1',
            'is_transport'        => false,
            'identifier'          => 2,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 50,
                    'box_id' => 'box1'
                ],
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 60,
                    'box_id' => 'box2'
                ]
            ]
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("仓库代码为「" . $data['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入入库单失败场景 - "SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传"
     * @group v2excel
     */
    public function testFailCommodityNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            InboundOrderExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 准备数据
        $data = [
            'trackingNumber'      => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->code,
            'is_official_shipper' => '是',
            'entry_type'          => '散卡',
            'remark'              => '备注',
            'SKU'                 => 3998318,
            'count'               => 50,
            'box_id'              => 'box1',
            'is_transport'        => false,
            'identifier'          => 2,
            'commodities'         => [
                [
                    'SKU'   => 3998318,
                    'count' => 50,
                    'box_id' => 'box1'
                ],
                [
                    'SKU'   => 3998319,
                    'count' => 60,
                    'box_id' => 'box2'
                ]
            ]
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("SKU为「" . $data['commodities'][0]['SKU'] . "」的产品不存在, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入入库单失败场景 - 发货类型为「整柜」时，整柜装载类型不能为空
     * @group v2excel
     */
    public function testFailLoadTypeNotNullWhenFull()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            InboundOrderExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 准备数据
        $data = [
            'trackingNumber'      => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->code,
            'is_official_shipper' => '否',
            'entry_type'          => '整柜',
            'load_type'          => null,
            'remark'              => '备注',
            'SKU'                 => 3998318,
            'count'               => 50,
            'box_id'              => 'box1',
            'is_transport'        => false,
            'identifier'          => 2,
            'commodities'         => [
                [
                    'SKU'   => 3998318,
                    'count' => 50,
                    'box_id' => 'box1'
                ],
                [
                    'SKU'   => 3998319,
                    'count' => 60,
                    'box_id' => 'box2'
                ]
            ]
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("发货类型为「整柜」时，整柜装载类型不能为空");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
