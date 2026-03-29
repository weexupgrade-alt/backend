<?php

namespace Tests\old\Unit\Jobs\SfExpress;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfTransferOrderConfirmStatus;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Database\Seeders\TestingSeeder;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use ReflectionClass;
use Tests\FeatureTestCase;
use Throwable;

class SfTransferOrderConfirmStatusTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);
    }

    /**
     * 创建一个指定状态的 SfTransferOrder 记录（绕过状态机的 creating 事件）
     */
    private function makeSfOrderWithState(OutboundOrder $outboundOrder, string $state, array $overrides = []): SfTransferOrder
    {
        $id = (int)(new Snowflake())->id();
        $now = now()->toDateTimeString();

        DB::table('sf_transfer_orders')->insert([
            'id'                         => $id,
            'outbound_order_id'          => $outboundOrder->id,
            'sf_user_id'                 => 1,
            'user_id'                    => $this->userId,
            'state'                      => $state,
            'transaction_id'             => SfTools::makeUniqueTransactionId(),
            'company_code'               => $this->companyCode,
            'warehouse_code'             => 'IL1',
            'erp_order'                  => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'                => 'SHIP' . $this->faker->unique()->randomNumber(6, true),
            'waybill_no'                 => 'SF' . $this->faker->unique()->randomNumber(8, true),
            'waybill_no_print_label_url' => 'https://example.com/label.pdf',
            'receiver_company'           => 'ACME LTD',
            'receiver_name'              => 'John Doe',
            'receiver_zip_code'          => '10001',
            'receiver_country'           => 'US',
            'receiver_address'           => '123 Test Street',
            'created_at'                 => $now,
            'updated_at'                 => $now,
        ]);

        return SfTransferOrder::find($id);
    }

    /**
     * @group SfExpress
     * 当顺丰转运出库单已被软删除时，任务应直接返回且不作更改
     * @throws LogicException|Throwable
     */
    public function testHandleEarlyReturnWhenSfOrderAlreadyDeleted(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);
        $sfOrder->delete();

        $job = new SfTransferOrderConfirmStatus($sfOrder);
        $job->handle();

        $this->assertNotNull(SfTransferOrder::withTrashed()->find($sfOrder->id)?->deleted_at);
        $this->assertNull(SfTransferOrder::withTrashed()->find($sfOrder->id)?->abnormal_reason);
    }

    /**
     * @group SfExpress
     * 库存不足场景：应写入 abnormal_reason，并将状态由 accepted 回滚至 cancelled
     * @throws LogicException|Throwable
     */
    public function testHandleInsufficientInventorySetsAbnormalReasonAndRollbackState(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $c2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);
        $bulkOrder->items()->create(['commodity_id' => $c2->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);
        $job->handle();

        $fresh = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($fresh->deleted_at, 'sf order should be soft deleted after confirm_fail');
        $this->assertEquals(SfTransferOrder::STATE_CANCELLED, $fresh->state, 'state should change to cancelled after confirm_fail');
        $this->assertNotEmpty($fresh->abnormal_reason, 'abnormal_reason should be set');
        $this->assertEquals(SfTransferOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL, $fresh->delete_reason, 'delete_reason should be confirm_fail');
        $this->assertTrue(
            str_contains($fresh->abnormal_reason, (string)$c1->SKU) || str_contains($fresh->abnormal_reason, (string)$c2->SKU),
            'abnormal_reason should mention at least one insufficient SKU'
        );

        $freshOutbound = OutboundOrder::withTrashed()->find($bulkOrder->id);
        $this->assertNotNull($freshOutbound->deleted_at, 'bulk outbound order should be soft deleted after confirm_fail');
    }

    /**
     * @group SfExpress
     * 确认出库单时应将 Job 推入队列（模型方法 confirmTransferOutboundOrder）
     * @throws LogicException
     */
    public function testConfirmTransferOutboundOrderQueuesJob(): void
    {
        Queue::fake();

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);
        $sfOrder->confirmTransferOutboundOrder();

        Queue::assertPushedOn('sf-express:transfer-order-confirm-status', SfTransferOrderConfirmStatus::class);
    }

    /**
     * @group SfExpress
     * 确认失败时应构建正确地推送数据并发送
     * @throws LogicException|Throwable
     */
    public function testHandleFailBuildsAndSendsCorrectPayload(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $c2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);
        $bulkOrder->items()->create(['commodity_id' => $c2->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new FakeSfTransferOrderConfirmStatus($sfOrder);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfOrder, $bulkOrder) {
            $this->assertSame('sf-transfer-order-confirm-fail', $pushType);
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.uri'), $uri);
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.service'), $request['serviceCode'] ?? '');
            $this->assertNotEmpty($request['requestId'] ?? null);

            $reqData = $request['requestData'] ?? [];
            $this->assertSame($sfOrder->company_code, $reqData['companyCode'] ?? null);
            $this->assertSame('ISCO_ORDER_CANCEL', $reqData['portalFunctionType'] ?? null);

            $input = $reqData['inputData'] ?? [];
            $this->assertSame($sfOrder->warehouse_code, $input['warehouseCode'] ?? null);
            $this->assertSame($sfOrder->erp_order, $input['erpNo'] ?? null);
            $this->assertNotEmpty($input['cancelReason'] ?? null);

            $this->assertSame($pushType, $logAppend['push_type'] ?? null);
            $this->assertSame($sfOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($bulkOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($bulkOrder->id, $logAppend['outbound_order_id'] ?? null);
            $this->assertEquals($sfOrder->id, $logAppend['sf_transfer_order_id'] ?? null);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);
    }

    /**
     * @group SfExpress
     * 测试 batchUuidAndUsers 参数能被正确设置
     * @throws Throwable
     */
    public function testHandleWithBatchUuidAndUsers(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);
        $sfOrder->delete();

        $batchUuidAndUsers = [
            'uuid'      => 'test-uuid-12345',
            'user_id'   => $this->userId,
            'role_name' => 'admin',
        ];

        $job = new SfTransferOrderConfirmStatus($sfOrder, $batchUuidAndUsers);
        $job->handle();

        $this->assertNotNull(SfTransferOrder::withTrashed()->find($sfOrder->id)?->deleted_at);
        $this->assertNull(SfTransferOrder::withTrashed()->find($sfOrder->id)?->abnormal_reason);
    }

    /**
     * @group SfExpress
     * 测试构造函数参数正确赋值
     */
    public function testConstructorAssignsPropertiesCorrectly(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);
        $batchUuidAndUsers = [
            'uuid'      => 'test-uuid-12345',
            'user_id'   => $this->userId,
            'role_name' => 'admin',
        ];

        $job = new SfTransferOrderConfirmStatus($sfOrder, $batchUuidAndUsers);

        $reflection = new ReflectionClass($job);

        $sfTransferOrderProp = $reflection->getProperty('sfTransferOrder');
        $this->assertSame($sfOrder, $sfTransferOrderProp->getValue($job));

        $batchUuidAndUsersProp = $reflection->getProperty('batchUuidAndUsers');
        $this->assertSame($batchUuidAndUsers, $batchUuidAndUsersProp->getValue($job));
    }

    /**
     * @group SfExpress
     * 测试构造函数默认参数为 null
     */
    public function testConstructorDefaultBatchUuidAndUsersIsNull(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        $reflection = new ReflectionClass($job);
        $batchUuidAndUsersProp = $reflection->getProperty('batchUuidAndUsers');
        $this->assertNull($batchUuidAndUsersProp->getValue($job));
    }

    /**
     * @group SfExpress
     * 测试无订单项时的行为
     * @throws Throwable
     */
    public function testHandleWithNoItems(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);
        $job->handle();

        $fresh = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($fresh);
    }

    /**
     * @group SfExpress
     * 测试内部 catch 块：当 cancel 事件失败时
     * @throws Throwable
     */
    public function testHandleInnerCatchWhenCancelFails(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        // 创建一个 shipped 状态的 SfTransferOrder，这样 cancel 事件会失败
        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_SHIPPED);

        $job = new FakeSfTransferOrderConfirmStatusWithInnerCatch($sfOrder);
        $job->handle();

        $this->assertTrue($job->innerCatchTriggered, 'Inner catch block should be triggered when cancel fails');

        $freshSf = SfTransferOrder::find($sfOrder->id);
        $this->assertNotNull($freshSf, 'SfTransferOrder should still exist when inner cancel fails');
        $this->assertNull($freshSf->deleted_at, 'SfTransferOrder should not be deleted when inner cancel fails');
    }

    /**
     * @group SfExpress
     * 测试单个商品库存不足时的错误信息
     * @throws Throwable
     */
    public function testHandleSingleItemInsufficientInventory(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 5]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);
        $job->handle();

        $fresh = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($fresh->deleted_at);
        $this->assertStringContainsString((string)$c1->SKU, $fresh->abnormal_reason);
        $this->assertStringContainsString('5', $fresh->abnormal_reason);
    }

    /**
     * @group SfExpress
     * 测试确认失败时 abnormal_reason 被正确设置
     * @throws Throwable
     */
    public function testHandleSetsAbnormalReasonOnFailure(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);
        $job->handle();

        $fresh = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($fresh->abnormal_reason);
        $this->assertStringContainsString('缺货', $fresh->abnormal_reason);
    }

    /**
     * @group SfExpress
     * 测试私有方法 sfAutoSubBox 通过反射直接调用
     * @throws Throwable
     */
    public function testSfAutoSubBoxViaReflection(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $c2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 2]);
        $bulkOrder->items()->create(['commodity_id' => $c2->id, 'count' => 3]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        $reflection = new ReflectionClass($job);
        $method = $reflection->getMethod('sfAutoSubBox');
        $method->invoke($job, $bulkOrder);

        $boxes = OutboundOrderBox::where('order_id', $bulkOrder->id)->get();
        $this->assertCount(5, $boxes, 'Should create 5 boxes (2 + 3)');

        foreach ($boxes as $box) {
            $items = $box->items;
            $this->assertCount(1, $items, 'Each box should have exactly 1 item');
            $this->assertEquals(1, $items->first()->count, 'Each box item count should be 1');
        }
    }

    /**
     * @group SfExpress
     * 测试私有方法 sfUploadSlip 通过反射直接调用
     * @throws Throwable
     */
    public function testSfUploadSlipViaReflection(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        $reflection = new ReflectionClass($job);
        $method = $reflection->getMethod('sfUploadSlip');
        $method->invoke($job, $bulkOrder);

        $freshOutbound = OutboundOrder::find($bulkOrder->id);
        $this->assertEquals('PAC_SS', $freshOutbound->shipping_channel_key, 'shipping_channel_key should be PAC_SS');
        $this->assertEquals(1, $freshOutbound->custom_channel, 'custom_channel should be 1');
        $this->assertNotNull($freshOutbound->packing_slip_url, 'packing_slip_url should be set');
        $this->assertStringContainsString('packing-slips/', $freshOutbound->packing_slip_url, 'packing_slip_url should contain packing-slips path');
    }

    /**
     * @group SfExpress
     * 测试私有方法 sfAutoFillTrackingNumber 通过反射直接调用
     * @throws Throwable
     */
    public function testSfAutoFillTrackingNumberViaReflection(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 2]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        // 先创建箱子
        $reflection = new ReflectionClass($job);
        $autoSubBoxMethod = $reflection->getMethod('sfAutoSubBox');
        $autoSubBoxMethod->invoke($job, $bulkOrder);

        // 调用 sfAutoFillTrackingNumber
        $method = $reflection->getMethod('sfAutoFillTrackingNumber');
        $method->invoke($job, $bulkOrder);

        // 验证所有箱子都有相同的追踪号（从 SfTransferOrder 获取）
        $expectedTrackingNo = $sfOrder->waybill_no;
        $boxes = OutboundOrderBox::where('order_id', $bulkOrder->id)->get();
        foreach ($boxes as $box) {
            $this->assertEquals($expectedTrackingNo, $box->tracking_no, 'All boxes should have the same tracking number');
        }
    }

    /**
     * @group SfExpress
     * 测试私有方法 sfConfirmTracking 无追踪号时抛出异常
     * @throws Throwable
     */
    public function testSfConfirmTrackingThrowsExceptionWhenNoTracking(): void
    {
        $this->expectException(LogicException::class);

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        // 创建箱子（无追踪号）
        $reflection = new ReflectionClass($job);
        $autoSubBoxMethod = $reflection->getMethod('sfAutoSubBox');
        $autoSubBoxMethod->invoke($job, $bulkOrder);

        // 调用 sfConfirmTracking 应该抛出异常
        $method = $reflection->getMethod('sfConfirmTracking');
        $method->invoke($job, $bulkOrder);
    }

    /**
     * @group SfExpress
     * 测试 sfAutoFillTrackingNumber 当追踪号已被完成的订单使用时抛出异常
     * @throws Throwable
     */
    public function testSfAutoFillTrackingNumberThrowsExceptionWhenDuplicateTracking(): void
    {
        $this->expectException(LogicException::class);

        $trackingNo = 'SFDUP' . $this->faker->unique()->randomNumber(6, true);

        // 创建一个订单，然后通过数据库直接更新 state
        $existingOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        // 直接更新数据库中的 state 为 finished
        DB::table('outbound_orders')->where('id', $existingOrder->id)->update(['state' => 'finished']);

        $existingBox = factory(OutboundOrderBox::class)->create([
            'order_id' => $existingOrder->id,
        ]);
        // tracking_no 不在 fillable 中，需要直接更新数据库
        DB::table('outbound_order_boxes')->where('id', $existingBox->id)->update(['tracking_no' => $trackingNo]);

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        // 创建 sfOrder 并设置相同的追踪号
        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);
        DB::table('sf_transfer_orders')->where('id', $sfOrder->id)->update(['waybill_no' => $trackingNo]);
        $sfOrder = SfTransferOrder::find($sfOrder->id);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        $reflection = new ReflectionClass($job);
        $autoSubBoxMethod = $reflection->getMethod('sfAutoSubBox');
        $autoSubBoxMethod->invoke($job, $bulkOrder);

        $method = $reflection->getMethod('sfAutoFillTrackingNumber');
        $method->invoke($job, $bulkOrder);
    }

    /**
     * @group SfExpress
     * 测试 sfConfirmTracking 成功场景 - 当所有箱子都有追踪号时
     * @throws Throwable
     */
    public function testSfConfirmTrackingSuccessWhenAllBoxesHaveTracking(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'        => $this->userId,
            'order_type'     => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'   => 1,
            'custom_channel' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        $reflection = new ReflectionClass($job);

        // 创建箱子
        $autoSubBoxMethod = $reflection->getMethod('sfAutoSubBox');
        $autoSubBoxMethod->invoke($job, $bulkOrder);

        // 填充追踪号
        $autoFillMethod = $reflection->getMethod('sfAutoFillTrackingNumber');
        $autoFillMethod->invoke($job, $bulkOrder);

        // 直接在数据库中设置状态为 waiting_for_tracking
        DB::table('outbound_orders')->where('id', $bulkOrder->id)->update(['state' => OutboundOrder::STATE_WAITING_FOR_TRACKING]);
        $bulkOrder->refresh();

        // 调用 sfConfirmTracking 应该成功
        $method = $reflection->getMethod('sfConfirmTracking');
        $method->invoke($job, $bulkOrder);

        // 验证订单状态变更
        $freshOutbound = OutboundOrder::find($bulkOrder->id);
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SHIP, $freshOutbound->state, 'State should be waiting_for_ship after confirm_tracking');
    }

    /**
     * @group SfExpress
     * 测试 packing_slip_url 路径包含正确的年份和月份格式
     * @throws Throwable
     */
    public function testSfUploadSlipSetsCorrectPackingSlipPathFormat(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        $reflection = new ReflectionClass($job);
        $method = $reflection->getMethod('sfUploadSlip');
        $method->invoke($job, $bulkOrder);

        $freshOutbound = OutboundOrder::find($bulkOrder->id);

        // 验证路径格式: packing-slips/YYYY/MM/uuid
        $expectedYear = date('Y');
        $expectedMonth = date('m');
        $this->assertStringContainsString("packing-slips/{$expectedYear}/{$expectedMonth}/", $freshOutbound->packing_slip_url, 'packing_slip_url should contain correct year and month');
    }

    /**
     * @group SfExpress
     * 测试 sfAutoFillTrackingNumber 允许未完成订单使用相同追踪号
     * @throws Throwable
     */
    public function testSfAutoFillTrackingNumberAllowsUnfinishedOrderWithSameTracking(): void
    {
        // 创建一个未完成的订单，使用相同的追踪号
        $existingOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
            'state'        => 'pending', // 未完成状态
        ]);
        factory(OutboundOrderBox::class)->create([
            'order_id'    => $existingOrder->id,
            'tracking_no' => 'SF99999999',
        ]);

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);

        // 使用相同的追踪号
        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);
        DB::table('sf_transfer_orders')->where('id', $sfOrder->id)->update(['waybill_no' => 'SF99999999']);
        $sfOrder = SfTransferOrder::find($sfOrder->id);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        // 创建箱子
        $reflection = new ReflectionClass($job);
        $autoSubBoxMethod = $reflection->getMethod('sfAutoSubBox');
        $autoSubBoxMethod->invoke($job, $bulkOrder);

        // 调用 sfAutoFillTrackingNumber 应该成功（因为现有订单未完成）
        $method = $reflection->getMethod('sfAutoFillTrackingNumber');
        $method->invoke($job, $bulkOrder);

        // 验证追踪号已设置
        $boxes = OutboundOrderBox::where('order_id', $bulkOrder->id)->get();
        foreach ($boxes as $box) {
            $this->assertEquals('SF99999999', $box->tracking_no, 'Tracking number should be set');
        }
    }

    /**
     * @group SfExpress
     * 测试 sfAutoSubBox 处理空订单项的情况
     * @throws Throwable
     */
    public function testSfAutoSubBoxWithEmptyItems(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        // 不创建订单项
        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new SfTransferOrderConfirmStatus($sfOrder);

        $reflection = new ReflectionClass($job);
        $method = $reflection->getMethod('sfAutoSubBox');
        $method->invoke($job, $bulkOrder);

        // 没有订单项时不应该创建箱子
        $boxes = OutboundOrderBox::where('order_id', $bulkOrder->id)->get();
        $this->assertCount(0, $boxes, 'Should create 0 boxes when no items');
    }
}

// @codingStandardsIgnoreStart
class FakeSfTransferOrderConfirmStatus extends SfTransferOrderConfirmStatus
{
    public bool $called = false;
    public array $seen = [];
    private $testFunc;

    public function sendRequestJson(array $request, array $logAppend, string $pushType, string $uri): ?array
    {
        $this->called = true;
        $this->seen = compact('request', 'logAppend', 'pushType', 'uri');
        if (is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType, $uri);
        }
        return ['success' => true];
    }

    public function setTestFunc($func): void
    {
        $this->testFunc = $func;
    }
}

/**
 * 用于测试内部 catch 块的 Fake 类
 */
class FakeSfTransferOrderConfirmStatusWithInnerCatch extends SfTransferOrderConfirmStatus
{
    public bool $innerCatchTriggered = false;
    public bool $called = false;

    public function sendRequestJson(array $request, array $logAppend, string $pushType, string $uri): ?array
    {
        $this->called = true;
        return ['success' => true];
    }

    public function handle(): void
    {
        parent::handle();
        $this->innerCatchTriggered = !$this->called;
    }
}
// @codingStandardsIgnoreEnd
