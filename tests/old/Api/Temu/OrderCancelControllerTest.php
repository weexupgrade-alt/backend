<?php

namespace Tests\old\Api\Temu;

use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class OrderCancelControllerTest extends FeatureTestCase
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
     * 测试取消订单（不带面单）成功
     */
    public function testOrderCancelSuccess()
    {
        //设置订单状态
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->userId]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->userId]);
        $batchOrder = $orderList->batchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $orderList->save();
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "batchOrderNo" => $batchOrder->batch_order_no,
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
        $this->postJson(route('temu.order.cancel'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true]);
        // 状态变更
        $this->assertEquals(TemuQueryBatchOrder::STATE_CANCELLED, $batchOrder->refresh()->currentState());
        $this->assertEquals(TemuQueryBatchOrderList::STATE_CANCELLED, $orderList->refresh()->currentState());
        // 断言数据已软删
        $this->assertNotNull($batchOrder->refresh()->deleted_at);
        $this->assertNotNull($orderList->refresh()->deleted_at);
        $this->assertNotNull($orderList->refresh()->delete_reason);
        $this->assertNotNull($outboundOrder->refresh()->deleted_at);
    }
    /**
     * @group Temu
     * 测试取消订单（带面单）成功
     */
    public function testBulkOrderCancelSuccess()
    {
        //设置订单状态
        $orderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->userId]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $batchOrder = $orderList->bulkBatchOrder;
        $this->assertNotNull($batchOrder);
        $batchOrder->state = TemuQueryCustomerLabelBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $orderList->bulk_outbound_order_id = $outboundOrder->id;
        $orderList->state = TemuQueryCustomerLabelBatchOrder::STATE_ACCEPTED;
        $orderList->save();
        $queryData = [
            "cwAccessToken" => $this->temuMap->cw_access_token,
            "batchOrderNo" => $batchOrder->batch_order_no,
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
        $this->postJson(route('temu.order.cancel'), $queryData)
            ->assertStatus(200)
            ->assertJsonFragment(['success' => true]);

        // 状态变更
        $this->assertEquals(TemuQueryCustomerLabelBatchOrder::STATE_CANCELLED, $batchOrder->refresh()->currentState());
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_CANCELLED, $orderList->refresh()->currentState());
        // 断言数据已软删
        $this->assertNotNull($batchOrder->refresh()->deleted_at);
        $this->assertNotNull($orderList->refresh()->deleted_at);
        $this->assertNotNull($orderList->refresh()->delete_reason);
        $this->assertNotNull($outboundOrder->refresh()->deleted_at);
    }
}
