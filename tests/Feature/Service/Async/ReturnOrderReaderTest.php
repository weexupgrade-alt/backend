<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\OrderItem;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnOrderReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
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
            'warehouse_id'       => $warehouse->id,
            'SKU'                => $commodity->SKU,
            'commodity_id'       => $commodity->id,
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
}
// @codingStandardsIgnoreEnd
