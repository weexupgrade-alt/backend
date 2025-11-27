<?php

namespace Tests\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Http\Controllers\Api\Temu\TemuController;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class CustomerLabelOrdersControllerTest extends FeatureTestCase
{
    use RefreshDatabase;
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
     * 测试创建带面单出库单成功
     */
    public function testCreateTemuQueryBulkBatchOrderSuccess()
    {
        Queue::fake();
        $batchNo = $this->faker->numerify('test-batch-order-no-###');
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $batchData = [
            "batchOrderNo" => $batchNo,
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => "{$commodity->SKU}",
                    "orderSn" => "o00001",
                    "qty" => "2"
                ],
            ],
            "platform" => "Temu",
            "carrierName" => "UPS_GRD",
            "carrierService" => "UPS Next Day Air",
            "trackingNumber" => "xxxxxxx",
            "shippingLabel" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "imgType" => "PDF",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchNo);

        //  断言已创建抽象层数据
        $this->assertNotNull(TemuQueryCustomerLabelBatchOrder::where('batch_order_no', $batchNo)->first());
        $this->assertNotNull($orderList = TemuQueryCustomerLabelBatchOrderList::where('batch_order_no', $batchNo)->first());
        $this->assertNotNull($orderList->bulkOutboundOrder);
        $this->assertEquals($orderList->bulkOutboundOrder->order_type, OutboundOrder::TYPE_CUSTOMER_LABEL);
    }

    /**
     * @group Temu
     * 测试创建带面单出库单产品被禁用的情况下 抛出正确的异常
     */
    public function testCreateTemuQueryBulkBatchOrderErroeWithCommodityEmpty()
    {
        Queue::fake();
        $batchNo = $this->faker->numerify('test-batch-order-no-###');
        // 创建一个 被禁用的产品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
            'state' => 'disabled',
        ]);
        $batchData = [
            "batchOrderNo" => $batchNo,
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => "{$commodity->SKU}",
                    "orderSn" => "o00001",
                    "qty" => "2"
                ],
            ],
            "platform" => "Temu",
            "carrierName" => "UPS_GRD",
            "carrierService" => "UPS Next Day Air",
            "trackingNumber" => "xxxxxxx",
            "shippingLabel" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "imgType" => "PDF",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $response = $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData);

        $response->assertStatus(200);
        $response->assertJsonFragment(['success' => false]);
        $this->assertEquals(
            TemuController::BULK_ORDER_CREATE_ERROR_FOR_COMMODITY_EMPTY['msg'],
            $response->json()['errorMsg']
        );
    }

    public function testStoreAdds92PrefixToFedexGroundEconomyTrackingNumber(): void
    {
        Queue::fake();
        $batchNo = $this->faker->numerify('test-batch-order-no-###');
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $batchData = [
            "batchOrderNo" => $batchNo,
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => "{$commodity->SKU}",
                    "orderSn" => "o00001",
                    "qty" => "2"
                ],
            ],
            "platform" => "Temu",
            "carrierName" => "FedEx",
            "carrierService" => "FedEx ground economy",
            "trackingNumber" => "61290359305340708778",
            "shippingLabel" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "imgType" => "PDF",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);
        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchNo);
        // 断言 temu_query_customer_label_batch_orders 表中tracking_number字段值为9261290359305340708778
        $this->assertDatabaseHas('temu_query_customer_label_batch_orders', [
            'tracking_number' => '61290359305340708778',
            'origin_tracking_number' => '61290359305340708778',
        ]);
    }
    /**
     * @group Temu
     * 测试重复创建出库单成功
     */
    public function testReCreateTemuQueryBulkBatchOrderSuccess()
    {
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->bulkBatchOrder;
        $batchData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => "SKU001",
                    "orderSn" => "o00001",
                    "qty" => "2"
                ],
            ],
            "platform" => "Temu",
            "carrierName" => "UPS_GRD",
            "carrierService" => "UPS Next Day Air",
            "trackingNumber" => "xxxxxxx",
            "shippingLabel" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "imgType" => "PDF",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            'target_app_key' => $this->faker->word(),
            "scene_id" => '57464976',
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchOrder->batch_order_no)
            ->assertSee(10);

        // 断言未重复创建逻辑层
        $this->assertEquals(1, TemuQueryCustomerLabelBatchOrder::count());
    }
    /**
     * @group Temu
     * 测试重复创建出库单失败 - 不支持的图片格式
     */
    public function testCreateTemuQueryBulkBatchOrderWrongImgTypeFail()
    {
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $batchData = [
            'batchOrderNo' => $this->faker->numerify('test-batch-order-no-###'),
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "logisticsProductList" => [],
            "orderList" => [[
                "cwSkuCode" => "{$commodity->SKU}",
                "orderSn" => "o00001",
                "qty" => "2"
            ]],
            "platform" => "Temu",
            "carrierName" => "UPS_GRD",
            "carrierService" => "UPS Next Day Air",
            "trackingNumber" => "xxxxxxx",
            "shippingLabel" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "imgType" => "jpeg",
            "imgRotateDegree" => "90",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            'target_app_key' => $this->faker->word(),
            "scene_id" => '57464976',
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => false])
            ->assertJsonFragment(['orderStatus' => 99]);
    }
    /**
     * @group Temu
     * 测试重复创建出库单失败 - 参数异常
     */
    public function testCreateTemuQueryBulkBatchOrderFail()
    {
        $batchData = [
            'batchOrderNo' => $this->faker->numerify('test-batch-order-no-###'),
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "logisticsProductList" => [],
            "orderList" => [[]],
            "platform" => "Temu",
            "carrierName" => "UPS_GRD",
            "carrierService" => "UPS Next Day Air",
            "trackingNumber" => "xxxxxxx",
            "shippingLabel" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "imgType" => "PDF",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            'target_app_key' => $this->faker->word(),
            "scene_id" => '57464976',
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => false])
            ->assertJsonFragment(['orderStatus' => 99]);
    }
    /**
     * @group Temu
     * 测试状态流转成功
     */
    public function testTemuQueryBulkBatchOrderListChangeState()
    {
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->bulkBatchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryCustomerLabelBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $orderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED;
        $orderList->save();
        $list = [
            TemuQueryCustomerLabelBatchOrder::STATE_SORTED  => 'sort',
            TemuQueryCustomerLabelBatchOrder::STATE_SHIPPED  => 'ship',
        ];
        foreach ($list as $state => $event) {
            $orderList->runEvent($event);
            $this->assertEquals($state, $batchOrder->refresh()->currentState());
        }
    }
}
