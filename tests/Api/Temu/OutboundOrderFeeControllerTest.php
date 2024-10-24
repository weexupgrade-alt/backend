<?php

namespace Tests\Api\Temu;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\Commodity;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\TemuSkuMap;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class OutboundOrderFeeControllerTest extends FeatureTestCase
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
     * 测试获取出库单费用失败 - 未找到订单
     */
    public function testGetOutboundOrderFeeFail()
    {
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "batchOrderNo" => $this->faker->word(),
            'trackingNumber' => $this->faker->word(),
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'cwAppKey' => $this->faker->word(),
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->postJson(route('temu.outbound-order-fee'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => false])
            ->assertJsonFragment(['errorCode' => "100012"]);
    }
    /**
     * @group Temu
     * 测试获取小包出库单费用成功
     */
    public function testGetOutboundOrderFeeSuccess()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->user_id = $this->userId;
        $batchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'warehouse_id' => 1
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
            'weight' => 10,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $orderList->save();

        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "batchOrderNo" => $batchOrder->batch_order_no,
            'trackingNumber' => $this->faker->word(),
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'cwAppKey' => $this->faker->word(),
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $res = $this->postJson(route('temu.outbound-order-fee'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['feeCode' => "SHIPPING"])
            ->json();
        // 断言费用不为0
        $this->assertGreaterThan(0, $res['result']['totalFee']);
    }
    /**
     * @group Temu
     * 测试获取三方面单出库单费用成功
     */
    public function testGetBulkOutboundOrderFeeSuccess()
    {
        $orderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->bulkBatchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->user_id = $this->userId;
        $batchOrder->state = TemuQueryBulkBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $outboundOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL, // 三方面单
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $outboundOrder->id,
            'shipping_channel_key' => null,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'type' => 'box',
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $outboundOrder->user_id,
            'weight' => 10,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $delivery->id,
            'orderable_type' => BulkOutboundOrderDelivery::class,
        ]);
        $orderList->bulk_outbound_order_id = $outboundOrder->id;
        $orderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $orderList->save();

        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "batchOrderNo" => $batchOrder->batch_order_no,
            'trackingNumber' => $this->faker->word(),
            'platform' => 'Temu',
            'cwProviderCode' => $this->faker->word(),
            'cwProviderName' => $this->faker->word(),
            "cwCustomCode" =>  $this->temuMap->cw_custom_code,
            'cwAppKey' => $this->faker->word(),
            'interface_type' => $this->faker->word(),
            'source_app_key' => $this->faker->word(),
            'target_app_key' => $this->faker->word(),
            'scene_id' => $this->faker->word(),
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $res = $this->postJson(route('temu.outbound-order-fee'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->json();
        // 断言费用不为0
        $this->assertGreaterThan(0, $res['result']['totalFee']);
        // 断言获取的尺寸重量单位转换后正确
        $this->assertEquals(100, $res['result']['length']);    // cm -> mm
        $this->assertEquals(100, $res['result']['width']);     // cm -> mm
        $this->assertEquals(100, $res['result']['height']);    // cm -> mm
        $this->assertEquals(10000, $res['result']['weight']);  // g -> mg
    }
}
