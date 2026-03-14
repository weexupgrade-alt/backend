<?php

namespace Tests\old\Api\Temu;

use App\Commodity;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Warehouse;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class OrdersControllerTest extends FeatureTestCase
{
    use WithFaker;

    private $userId;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $this->userId = $temuMap->user_id;
    }

    /**
     * @group Temu
     * 测试创建出库单成功
     */
    public function testCreateTemuQueryBatchOrderSuccess()
    {
        Queue::fake();
        $batchNo = $this->faker->numerify('test-batch-order-no-###');
        $commodity = factory(Commodity::class)->create([
            'width' => 1,
            'length' => 1,
            'height' => 1,
            'weight' => 1,
            'user_id' => $this->userId
        ]);
        $channelKey = 'ZIPTO_EXP';
        $warehouse = Warehouse::find(1);
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $warehouse->id, 'channel_key' => $channelKey]);

        $batchData = [
            "batchOrderNo" => $batchNo,
             "consignee" => [
                "addressLine1" => "address1 Postfiliale 560",
                "addressLine2" => null,
                "cityName" => "Mayo",
                "email" => "1receivertest@w.com.cn",
                "houseNo" => "12345",
                "mobile" => "1234567890",
                "postCode" => "32066",
                "receiptName" => "apitestlong001",
                "regionCode" => "US",
                "stateName" => "FL"
            ],
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => $warehouse->code,
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.create",
            "logisticsProductList" => [$channelKey],
            "orderList" => [
                [
                    "cwSkuCode" => (string)$commodity->SKU,
                    "orderSn" => "o00001",
                    "qty" => 2
                ],
            ],
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => "57464976",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchNo);

        //  断言已创建抽象层数据
        $this->assertNotNull(TemuQueryBatchOrder::where('batch_order_no', $batchNo)->first());
        $this->assertNotNull($orderList = TemuQueryBatchOrderList::where('batch_order_no', $batchNo)->first());
        $this->assertNotNull($orderList->outboundOrder);
        $this->assertEquals($orderList->outboundOrder->order_type, OutboundOrder::TYPE_OUTBOUND_ORDER);
    }
    /**
     * @group Temu
     * 测试重复创建出库单成功
     */
    public function testReCreateTemuQueryBatchOrderSuccess()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $batchData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
             "consignee" => [
                "addressLine1" => "address1 Postfiliale 560",
                "addressLine2" => null,
                "cityName" => "Mayo",
                "email" => "1receivertest@w.com.cn",
                "houseNo" => "12345",
                "mobile" => "1234567890",
                "postCode" => "32066",
                "receiptName" => "apitestlong001",
                "regionCode" => "US",
                "stateName" => "FL"
            ],
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => 'IL1',
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.create",
            "logisticsProductList" => ['UPS_GRD'],
            "orderList" => [
                [
                    "cwSkuCode" => 'SKU001',
                    "orderSn" => "o00001",
                    "qty" => 2
                ],
            ],
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchOrder->batch_order_no)
            ->assertSee(10);

        // 断言未重复创建逻辑层
        $this->assertEquals(1, TemuQueryBatchOrder::count());
    }
    /**
     * @group Temu
     * 测试重复创建出库单失败 - 参数异常
     */
    public function testCreateTemuQueryBatchOrderFail()
    {
        $commodity = factory(Commodity::class)->create([
            'width' => 10,
            'length' => 10,
            'height' => 10,
            'weight' => 10,
            'user_id' => $this->userId
        ]);
        $batchData = [
            'batchOrderNo' => $this->faker->numerify('test-batch-order-no-###'),
            "consignee" => [
                "addressLine1" => "address1 Postfiliale 560",
                "addressLine2" => null,
                "cityName" => "Mayo",
                "email" => "1receivertest@w.com.cn",
                "houseNo" => "12345",
                "mobile" => "1234567890",
                "postCode" => "32066",
                "receiptName" => "apitestlong001",
                "regionCode" => "US",
                "stateName" => "FL"
            ],
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => 'IL1',
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.create",
            "logisticsProductList" => ['UPS_GRD'],
            "orderList" => [
                [
                    "cwSkuCode" => (string)$commodity->SKU,
                    "orderSn" => "o00001",
                    "qty" => 2
                ],
            ],
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => '57464976',
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true]);
        $this->postJson(route('temu.warehouse.order.create'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => false])
            ->assertJsonFragment(['orderStatus' => 99]);
    }
    /**
     * @group Temu
     * 测试状态流转成功
     */
    public function testTemuQueryBatchOrderListChangeState()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $orderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $orderList->save();
        $list = [
            TemuQueryBatchOrder::STATE_SORTED  => 'sort',
            TemuQueryBatchOrder::STATE_SHIPPED  => 'ship',
        ];
        foreach ($list as $state => $event) {
            $orderList->runEvent($event);
            $this->assertEquals($state, $batchOrder->refresh()->currentState());
        }
    }
    /**
     * @group Temu
     * 测试查询一件代发订单状态成功 - 已发货
     */
    public function testTemuQueryOrdersInfoGetSuccess()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryBatchOrder::STATE_SHIPPED;
        $batchOrder->save();
        $orderList->state = TemuQueryBatchOrderList::STATE_SHIPPED;
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->split_order_list = [
            "211-01968000445992236" => [[
                "qty" => 1,
                "orderSn" => "211-01968000445992236",
                "cwSkuCode" => "JD001"
            ]]
        ];
        $orderList->save();
        $queryData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "interface_type" => "bg.certified.warehouse.order.info.get",
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $this->postJson(route('temu.warehouse.order.info.get'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchOrder->batch_order_no)
            ->assertSee($batchOrder->status);
    }
    /**
     * @group Temu
     * 测试查询一件代发订单状态成功 - 已删除
     */
    public function testTemuQueryOrdersInfoGetDeletedSuccess()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $this->assertNotNull($batchOrder);
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->delete_reason = $this->faker->word();
        $orderList->save();
        $batchOrder->runEvent('cancel');
        $queryData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "interface_type" => "bg.certified.warehouse.order.info.get",
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $this->postJson(route('temu.warehouse.order.info.get'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchOrder->batch_order_no)
            ->assertSee($batchOrder->status)
            ->assertSee($orderList->delete_reason);
    }
    /**
     * @group Temu
     * 测试查询带面单订单状态成功
     */
    public function testTemuQueryBatchOrdersInfoGetSuccess()
    {
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->userId]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->bulkBatchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryCustomerLabelBatchOrder::STATE_SHIPPED;
        $batchOrder->save();
        $orderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_SHIPPED;
        $orderList->bulk_outbound_order_id = $outboundOrder->id;
        $orderList->save();
        $queryData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "interface_type" => "bg.certified.warehouse.order.info.get",
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $this->postJson(route('temu.warehouse.order.info.get'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchOrder->batch_order_no)
            ->assertSee($batchOrder->status);
    }
    /**
     * @group Temu
     * 测试查询带面单订单状态成功 - 已删除
     */
    public function testTemuQueryBatchOrdersInfoGetDeletedSuccess()
    {
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->userId]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->userId, 'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $batchOrder = $orderList->bulkBatchOrder;
        $this->assertNotNull($batchOrder);
        $orderList->bulk_outbound_order_id = $outboundOrder->id;
        $orderList->delete_reason = $this->faker->word();
        $orderList->save();
        $batchOrder->runEvent('cancel');
        $queryData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "interface_type" => "bg.certified.warehouse.order.info.get",
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $this->postJson(route('temu.warehouse.order.info.get'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchOrder->batch_order_no)
            ->assertSee($batchOrder->status)
            ->assertSee($orderList->delete_reason);
    }
    /**
     * @group Temu
     * 测试查询带面单订单状态失败 - 未找到
     */
    public function testTemuBatchOrdersInfoGetFailed()
    {
        $queryData = [
            "batchOrderNo" => $this->faker->word(),
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "interface_type" => "bg.certified.warehouse.order.info.get",
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $this->postJson(route('temu.warehouse.order.info.get'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => false]);
    }
    /**
     * @group Temu
     * 测试查询一件代发订单状态失败 - 异常
     */
    public function testTemuQueryOrdersInfoGetFailedWithException()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryBatchOrder::STATE_SHIPPED;
        $batchOrder->save();
        $orderList->state = TemuQueryBatchOrderList::STATE_SHIPPED;
        $orderList->save();
        $queryData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "interface_type" => "bg.certified.warehouse.order.info.get",
            "platform" => "Temu",
            'cwAppKey' => $this->faker->word(),
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "target_app_key" => "b9ba9f42d42a7263d26152a96f"
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);

        $this->postJson(route('temu.warehouse.order.info.get'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => false]);
    }
}
