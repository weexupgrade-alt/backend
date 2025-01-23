<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\ReturnPlanEntry;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Return\ReturnPlanEntryReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use App\Exceptions\LogicException;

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
            'warehouse_id'    => $warehouse->code,
            'is_truck'        => '是',
            'is_check_repair' => '否',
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
                ],
                [
                    'trackingNumber' => 123456789,
                    'barCode'        => $commodity2->barCode,
                    'count'          => 200,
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

    /**
     * 测试导入退仓失败场景 - "Line: " . $orderData['identifier'] . " 代码为「" . $orderData['warehouse_id'] . "」的仓库不存在, 请检查后重新上传"
     * @group v2excel
     */
    public function testFailWarehouseNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            ReturnPlanEntryExcelReader::class,
            '',
            ['6']
        );

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'    => '123456',
            'is_truck'        => '是',
            'is_check_repair' => '否',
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
                ],
            ],
        ];

        // 异步导入插入数据库方法
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Line: 6 代码为「123456」的仓库不存在, 请检查后重新上传");
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入退仓失败场景 - 维修检测退仓计划每箱货物都必须包含图片，请补充条码 $commodity->barCode 的图片
     * @group v2excel
     */
    public function testFailCommodityImageNotExist()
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

        // 准备数据
        $data = [
            'warehouse_id'    => $warehouse->code,
            'is_truck'        => '是',
            'is_check_repair' => '是',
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
                ],
            ],
        ];

        // 异步导入插入数据库方法
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("维修检测退仓计划每箱货物都必须包含图片，请补充条码 $commodity->barCode 的图片");
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入退仓失败场景 - 无维修检测业务权限，请联系客服开通
     * @group v2excel
     */
    public function testFailUserCanUseCheckRepair()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            ReturnPlanEntryExcelReader::class,
            '',
            ['6']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个无维修检测业务权限的用户
        $user = User::query()->where('id', $this->userId)->first();
        $user->can_use_check_repair = false;

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'    => $warehouse->code,
            'is_truck'        => '是',
            'is_check_repair' => '是',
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
                ],
            ],
        ];

        // 修改用户权限
        $user = User::query()->where('id', $this->userId)->first();
        $user->can_use_check_repair = false;
        $user->save();

        // 异步导入插入数据库方法
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("无维修检测业务权限，请联系客服开通");
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
