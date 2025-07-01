<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\OrderAddress;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderBillToThirdReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundBillToThirdReaderTest extends FeatureTestCase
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
        $this->reader = new OutboundOrderBillToThirdReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入平台自提直连成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrderBillToThirdExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);


        // 准备数据
        $data = [
            'reference_1'                  => '336736973',
            'reference_2'                  => null,
            'warehouse_id'                 => $warehouse->id,
            'shipto|contact_man'           => "Julie Tatom",
            'shipto|phone'                 => 9365542308,
            'shipto|email'                 => null,
            'shipto|street1'               => "210 Main St.",
            'shipto|street2'               => null,
            'shipto|city'                  => "Tenaha",
            'shipto|state'                 => "TX",
            'shipto|postal_code'           => "75974",
            'shipto|country'               => "US",
            'package_type'                 => 'custom',
            'barCode'                      => $commodity->barCode,
            'count'                        => 1,
            'shipping_channel_key'         => 'UPS_GRD',
            'bill_third_party_account'     => null,
            'bill_third_party_postal_code' => null,
            'shipfrom|contact_man'         => null,
            'shipfrom|phone'               => null,
            'identifier'                   => 2,
            'commodities'                  => [
                [
                    'barCode' => $commodity->barCode,
                    'count'   => 1,
                    'commodity_id' => $commodity->id,
                ]
            ],
            'user_id'                  => '80000',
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
        $this->assertEquals(BulkOutboundOrder::TYPE_BILL_TO_THIRD, $order->order_type);
        $this->assertEquals($data['bill_third_party_account'], $order->bill_third_party_account);
        $this->assertEquals($data['bill_third_party_postal_code'], $order->bill_third_party_postal_code);
        // deliveries
        $shipFrom = OrderAddress::query()->latest()->first();
        $this->assertEquals($data['shipping_channel_key'], $order->shipping_channel_key);
        $this->assertEquals($data['reference_1'], $order->reference_1);
        $this->assertEquals($data['shipto|contact_man'], $shipFrom->contact_name);
        $this->assertEquals($data['shipto|phone'], $shipFrom->phone);
        $this->assertEquals($data['shipto|street1'], $shipFrom->street1);
        $this->assertEquals($data['shipto|street2'], $shipFrom->street2);
        $this->assertEquals($data['shipto|country'], $shipFrom->country);
        $this->assertEquals($data['shipto|postal_code'], $shipFrom->postal_code);
        $this->assertEquals($data['shipto|state'], $shipFrom->state);
        $this->assertEquals($data['shipto|city'], $shipFrom->city);
    }
}
// @codingStandardsIgnoreEnd
