<?php

namespace Tests\Unit\Jobs\Temu;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\Commodity;
use App\Jobs\Temu\BulkOrderConfirmStatus;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOrderConfirmStatusTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private $user;
    private $commodity;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $user = User::find($temuMap->user_id);
        $user->email_verify = true;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $sku = array_get($temuMap->skus, 0);
        $this->commodity = Commodity::where('SKU', $sku)->first();
    }

    /**
     * @group Temu
     * 测试推送带面单出库单确认队列
     */
    public function testTemuQueryBulkBatchOrderListConfirmOutboundOrder()
    {
        Queue::fake();
        $bulkOrder = factory(BulkOutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkBatchOrderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $bulkBatchOrderList->confirmBulkOutboundOrder();
        Queue::assertPushedOn('temu:bulk-order-confirm-status', BulkOrderConfirmStatus::class);
    }
    /**
     * @group Temu
     * 测试带面单出库单确认失败信息推送 - 成功
     */
    public function testBulkOrderConfirmStatusErrorPushSuccess()
    {
        $batchOrderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkOrder = factory(BulkOutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOrder->id,
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkCommodity2 = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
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
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity2->id,
            'count' => 1,
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulkCommodity2->id,
            'count' => 1,
        ]);
        // 模拟一个确认会抛异常的状态
        // $bulkOrder->changeState(BulkOutboundOrder::STATE_SORTED);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $batchOrderList->save();
        $instance = new FakeBulkOrderConfirmStatus(
            $batchOrderList
        );
        // 出库单确认失败
        $instance->setTestFunc(function ($request, $logAppend, $pushType) use ($bulkOrder, $batchOrderList, $bulkCommodity, $bulkCommodity2) {
            // 推送失败关联数据删除
            $this->assertNotNull($bulkOrder->refresh()->deleted_at);
            $this->assertNotNull($batchOrderList->refresh()->deleted_at);
            // 系统标记删除原因
            $this->assertNotNull($batchOrderList->refresh()->delete_reason);
            $this->assertEquals('bulk.confirm.fail.outbound.order.status.change.push', $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('batchOrderNo', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('orderSnList', $request);
            $this->assertArrayHasKey('failCode', $request);
            $this->assertArrayHasKey('failReason', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
            // 报错原因SKU库存不足
            $this->assertStringContainsString($bulkCommodity->SKU, $request['failReason']);
            $this->assertStringContainsString($bulkCommodity2->SKU, $request['failReason']);
        });
        $instance->handle();
    }
}
// @codingStandardsIgnoreStart
class FakeBulkOrderConfirmStatus extends BulkOrderConfirmStatus
{
    private $testFunc;
    /**
     * 重写sendRequest方法，校验传参
     */
    public function sendRequest(array $request, array $logAppend, string $pushType): ?array
    {
        if(is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType);
        }
    }
    public function setTestFunc($func)
    {
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd
