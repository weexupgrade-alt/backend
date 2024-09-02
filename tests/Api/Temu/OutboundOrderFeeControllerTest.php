<?php

namespace Tests\Api\Temu;

use App\Commodity;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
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
     * 测试获取出库单费用成功
     */
    public function testGetOutboundOrderFeeSuccess()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->user_id = $this->userId;
        $batchOrder->state = TemuQueryBatchOrder::STATE_MULTI_CASTED;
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
            "platform" => 'Temu',
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "batchOrderNo" => $batchOrder->batch_order_no
        ];
        $queryData['sign'] = TemuTools::makeSign($queryData);
        $this->json('GET', route('temu.outbound-order-fee'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true])
            ->assertJsonFragment(['feeCode' => "SHIPPING"]);
    }
}
