<?php

namespace Tests\Api\Temu;

use App\BulkCommodity;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class BulkOrdersControllerTest extends FeatureTestCase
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
     * 测试创建带面单出库单成功
     */
    public function testCreateTemuQueryBulkBatchOrderSuccess()
    {
        $batchNo = $this->faker->numerify('test-batch-order-no-###');
        $commodity = factory(BulkCommodity::class)->create(
            ['user_id' => $this->userId]
        );
        $batchData = [
            "batchOrderNo" => $batchNo,
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" => "10000",
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => "{$commodity->SKU}",
                    "orderSn" => "o00001",
                    "qty" => "2"
                ],
            ],
            "platform" => "Temu",
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "carrier_name" => "UPS",
            "carrier_service" => "UPS Next Day Air",
            "tracking_number" => "xxxxxxx",
            "shipping_label" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "img_type" => "PDF"
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchNo);

        //  断言已创建抽象层数据
        $this->assertNotNull(TemuQueryBulkBatchOrder::where('batch_order_no', $batchNo)->first());
        $this->assertNotNull($orderList = TemuQueryBulkBatchOrderList::where('batch_order_no', $batchNo)->first());
        $this->assertNotNull($orderList->bulkOutboundOrder);
    }
    /**
     * @group Temu
     * 测试重复创建出库单成功
     */
    public function testReCreateTemuQueryBulkBatchOrderSuccess()
    {
        $orderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->bulkBatchOrder;
        $batchData = [
            "batchOrderNo" => $batchOrder->batch_order_no,
            "createOrderTs" => Carbon::now()->timestamp,
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "cwCustomCode" => "10000",
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "logisticsProductList" => [],
            "orderList" => [
                [
                    "cwSkuCode" => "SKU001",
                    "orderSn" => "o00001",
                    "qty" => "2"
                ],
            ],
            "platform" => "Temu",
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "carrier_name" => "UPS",
            "carrier_service" => "UPS Next Day Air",
            "tracking_number" => "xxxxxxx",
            "shipping_label" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "img_type" => "PDF"
        ];
        $batchData['sign'] = TemuTools::makeSign($batchData);

        $this->postJson(route('temu.warehouse.order.create.with.label'), $batchData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertSee($batchOrder->batch_order_no)
            ->assertSee($batchOrder->status);

        // 断言未重复创建逻辑层
        $this->assertEquals(1, TemuQueryBulkBatchOrder::count());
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
            "cwCustomCode" => "10000",
            "cwProviderCode" => "XX",
            "cwProviderName" => "XXXX",
            "cwWarehouseCode" => "IL1",
            "cwWarehouseRegionCode" => "US",
            "interface_type" => "bg.certified.warehouse.order.createWithLabel",
            "logisticsProductList" => [],
            "orderList" => [[]],
            "platform" => "Temu",
            "scene_id" => 57464976,
            "source_app_key" => "b6817d656d6cd7777cacc44fa",
            "carrier_name" => "UPS",
            "carrier_service" => "UPS Next Day Air",
            "tracking_number" => "xxxxxxx",
            "shipping_label" => "xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
            "img_type" => "PDF"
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
        $orderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->bulkBatchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryBulkBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $orderList->state = TemuQueryBulkBatchOrderList::STATE_ACCEPTED;
        $orderList->save();
        $orderList->confirmBulkOutboundOrder();
        $this->assertEquals(TemuQueryBulkBatchOrder::STATE_MULTI_CASTED, $batchOrder->currentState());
        $list = [
            TemuQueryBulkBatchOrder::STATE_SORTED  => 'sort',
            TemuQueryBulkBatchOrder::STATE_PACKED  => 'pack',
            TemuQueryBulkBatchOrder::STATE_SHIPPED  => 'ship',
        ];
        foreach ($list as $state => $event) {
            $orderList->runEvent($event);
            $this->assertEquals($state, $batchOrder->refresh()->currentState());
        }
    }
}
