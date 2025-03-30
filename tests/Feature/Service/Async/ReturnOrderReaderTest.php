<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\OrderItem;
use App\ReturnOrder;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Return\ReturnOrderExcelReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Return\ReturnOrderReader;
use App\User;
use App\Warehouse;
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

class ReturnOrderReaderTest extends FeatureTestCase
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
        $this->reader = new ReturnOrderReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入产品成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            ReturnOrderExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'       => $warehouse->code,
            'SKU'                => $commodity->SKU,
            'count'              => 10,
            'street1'            => $this->faker()->address,
            'street2'            => $this->faker()->address,
            'street3'            => $this->faker()->address,
            'postal_code'        => $this->faker()->postcode,
            'contact_name'       => $this->faker()->name,
            'country'            => 'CN',
            'state'              => '广东省',
            'city'               => '深圳市',
            'phone'              => $this->faker()->phoneNumber,
            'shippingChannelKey' => 'UPS_GRD',
            'identifier'         => '2',
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $resBackendTask = BackendTask::query()->where('id', $createBackendTask['id'])->first();
        $this->assertNotNull($resBackendTask);
        $this->assertEquals(500, $resBackendTask->status);
        // 根据订单号查询退件
        $resOrderItem = OrderItem::query()->latest()->first();
        $this->assertNotNull($resOrderItem);
        $this->assertEquals($commodity->id, $resOrderItem->commodity_id);
    }

    /**
     * 测试导入退件订单仓库是否不存在失败场景
     * @group v2excel
     */
    public function testWarehouseNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'       => '123',
            'SKU'                => $commodity->SKU,
            'count'              => 10,
            'street1'            => $this->faker()->address,
            'street2'            => $this->faker()->address,
            'street3'            => $this->faker()->address,
            'postal_code'        => $this->faker()->postcode,
            'contact_name'       => $this->faker()->name,
            'country'            => 'CN',
            'state'              => '广东省',
            'city'               => '深圳市',
            'phone'              => $this->faker()->phoneNumber,
            'shippingChannelKey' => 'UPS_GRD',
            'identifier'         => '2',
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("仓库不存在, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入退件订单产品不存在失败场景
     * @group v2excel
     */
    public function testCommodityNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 准备数据
        $data = [
            'warehouse_id'       => $warehouse->code,
            'SKU'                => '123',
            'count'              => 10,
            'street1'            => $this->faker()->address,
            'street2'            => $this->faker()->address,
            'street3'            => $this->faker()->address,
            'postal_code'        => $this->faker()->postcode,
            'contact_name'       => $this->faker()->name,
            'country'            => 'CN',
            'state'              => '广东省',
            'city'               => '深圳市',
            'phone'              => $this->faker()->phoneNumber,
            'shippingChannelKey' => 'UPS_GRD',
            'identifier'         => '2',
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("产品不存在, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入退件订单产品数量为空失败场景
     * @group v2excel
     */
    public function testCountEmpty()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'       => $warehouse->code,
            'SKU'                => $commodity->SKU,
            'count'              => '',
            'street1'            => $this->faker()->address,
            'street2'            => $this->faker()->address,
            'street3'            => $this->faker()->address,
            'postal_code'        => $this->faker()->postcode,
            'contact_name'       => $this->faker()->name,
            'country'            => 'CN',
            'state'              => '广东省',
            'city'               => '深圳市',
            'phone'              => $this->faker()->phoneNumber,
            'shippingChannelKey' => 'UPS_GRD',
            'identifier'         => '2',
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("数量不能为空, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入退件订单产品数量为0失败场景
     * @group v2excel
     */
    public function testCountZero()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            CommodityExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'       => $warehouse->code,
            'SKU'                => $commodity->SKU,
            'count'              => 0,
            'street1'            => $this->faker()->address,
            'street2'            => $this->faker()->address,
            'street3'            => $this->faker()->address,
            'postal_code'        => $this->faker()->postcode,
            'contact_name'       => $this->faker()->name,
            'country'            => 'CN',
            'state'              => '广东省',
            'city'               => '深圳市',
            'phone'              => $this->faker()->phoneNumber,
            'shippingChannelKey' => 'UPS_GRD',
            'identifier'         => '2',
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("数量不能小于1, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入退件订单物流渠道不允许失败场景
     * @group v2excel
     */
    public function testShippingChannelKeyError()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            ReturnOrderExcelReader::class,
            '',
            ['2']
        );
        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'warehouse_id'       => $warehouse->code,
            'SKU'                => $commodity->SKU,
            'count'              => 10,
            'street1'            => $this->faker()->address,
            'street2'            => $this->faker()->address,
            'street3'            => $this->faker()->address,
            'postal_code'        => $this->faker()->postcode,
            'contact_name'       => $this->faker()->name,
            'country'            => 'CN',
            'state'              => '广东省',
            'city'               => '深圳市',
            'phone'              => $this->faker()->phoneNumber,
            'shippingChannelKey' => '123',
            'identifier'         => '2',
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("不允许的退件物流渠道, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
