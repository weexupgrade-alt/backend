<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\CustomerLabelOrderCancelStatus;
use App\Jobs\Temu\TimeOutRetry;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\Temu\TemuQueryPushErrorLog;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class TimeOutRetryTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private User $user;
    private Commodity $commodity;
    private TemuSkuMap $temuMap;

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
     * 测试大宗出库单取消信息推送 - 超时重试
     */
    public function testHasSeeTimeOutQueue()
    {
        // 模拟 Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        Queue::fake();
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkBatchOrder = $bulkBatchOrderList->bulkBatchOrder;
        $bulkBatchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $bulkBatchOrder->save();
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id, 'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder->save();
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED;
        $bulkBatchOrderList->save();
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED, $bulkBatchOrderList->refresh()->state);
        $job = new CustomerLabelOrderCancelStatus($bulkOrder, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_DRAFT);
        $job->handle();
        Queue::assertPushedOn('temu:time-out-retry', TimeOutRetry::class);
    }


    /**
     * @group Temu
     * 测试超时重试任务 - 处理超时异常
     */
    public function testTimeOutRetryHandleTimeout()
    {
        $pushId = TemuTools::makeUniqueJobId();
        $pushType = 'bulk.outbound.order.rollback.status.change.push';
        factory(TemuQueryPushErrorLog::class)->create([
            'push_id'     => $pushId,
            'push_type'   => $pushType,
            'retry_times' => 0,
            'request'     => ['orderStatus' => 50], // 针对状态变更推送
            'append'      => []
        ]);
        // 2. Mock Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        // 3. Mock 队列
        Queue::fake();
        // 4. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 5. 断言已推送到重试队列
        Queue::assertPushedOn('temu:time-out-retry', TimeOutRetry::class);
    }


    /**
     * @group Temu
     * 测试超时重试任务 - 没有找到对应的 TemuQueryPushErrorLog
     */
    public function testTimeOutRetryHandleNoLogFound()
    {
        $pushId = TemuTools::makeUniqueJobId();
        $pushType = 'bulk.outbound.order.rollback.status.change.push';
        // 1. Mock Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        // 2. Mock 队列
        Queue::fake();
        // 3. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 4. 断言没有推送到重试队列
        Queue::assertNotPushed(TimeOutRetry::class);
    }


    /**
     * @group Temu
     * 测试超时重试任务 - 超过最大重试次数
     */
    public function testTimeOutRetryHandleMaxRetryExceeded()
    {
        $pushId = TemuTools::makeUniqueJobId();
        $pushType = 'bulk.outbound.order.rollback.status.change.push';
        // 1. Mock Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        // 2. Mock 队列
        Queue::fake();
        // 3. 创建 TemuQueryPushErrorLog 并设置重试次数为最大值
        factory(TemuQueryPushErrorLog::class)->create([
            'push_id'     => $pushId,
            'push_type'   => $pushType,
            'retry_times' => config('temu.time_out_retry_times'), // 设置为最大重试次数 - 1
            'request'     => ['orderStatus' => 50], // 针对状态变更推送
            'append'      => []
        ]);
        // 4. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 5. 断言没有推送到重试队列
        Queue::assertNotPushed(TimeOutRetry::class);
    }


    /**
     * @group Temu
     * 测试超时重试任务 - 超过最大重试次数后不再推送到重试队列
     */
    public function testTimeOutRetryHandleMaxRetryNotPushed()
    {
        $pushId = TemuTools::makeUniqueJobId();
        $pushType = 'bulk.outbound.order.rollback.status.change.push';
        // 1. Mock Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        // 2. Mock 队列
        Queue::fake();
        // 3. 创建 TemuQueryPushErrorLog 并设置重试次数为最大值
        factory(TemuQueryPushErrorLog::class)->create([
            'push_id'     => $pushId,
            'push_type'   => $pushType,
            'retry_times' => config('temu.time_out_retry_times') - 1, // 设置为最大重试次数 - 1
            'request'     => ['orderStatus' => 50], // 针对状态变更推送
            'append'      => []
        ]);
        // 4. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 5. 断言没有推送到重试队列
        Queue::assertNotPushed(TimeOutRetry::class);
    }


    /**
     * @group Temu
     * 测试 bg.certified.warehouse.order.shippingInfo.push
     */
    public function testOrderShippingInfoPush()
    {
        $pushId = TemuTools::makeUniqueJobId();
        $pushType = config('temu.common_uri.order-shipping-info-push');
        $temuQueryPushErrorLog = factory(TemuQueryPushErrorLog::class)->create([
            'push_id'     => $pushId,
            'push_type'   => $pushType,
            'retry_times' => 0,
            'request'     => ['orderStatus' => 50], // 针对状态变更推送
            'append'      => []
        ]);
        // 2. Mock Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        // 3. Mock 队列
        Queue::fake();
        // 4. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 5. 断言没有推送到重试队列
        Queue::assertNotPushed(TimeOutRetry::class);
        // 修改 temu_query_push_error_log 的 temu_query_order_lists_id
        // 创建TemuQueryBatchOrderList
        $orderListId = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id])->id;
        $appendData = $temuQueryPushErrorLog->getAttribute('append');
        $appendData['temu_query_order_lists_id'] = $orderListId;
        $temuQueryPushErrorLog->setAttribute('append', $appendData);
        // 保存修改后的记录
        $temuQueryPushErrorLog->save();
        // 6. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 7. 断言已推送到重试队列
        Queue::assertPushedOn('temu:time-out-retry', TimeOutRetry::class);
    }


    /**
     * @group Temu
     * 测试 bg.certified.warehouse.order.status.change
     */
    public function testOrderStatusChangePush()
    {
        $pushId = TemuTools::makeUniqueJobId();
        $pushType = config('temu.common_uri.order-status-change');
        factory(TemuQueryPushErrorLog::class)->create([
            'push_id'     => $pushId,
            'push_type'   => $pushType,
            'retry_times' => 0,
            'request'     => ['orderStatus' => 50], // 针对状态变更推送
            'append'      => []
        ]);
        // 2. Mock Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        // 3. Mock 队列
        Queue::fake();
        // 4. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 5. 断言已推送到重试队列
        Queue::assertPushedOn('temu:time-out-retry', TimeOutRetry::class);
    }


    /**
     * @group Temu
     * 测试未处理的 bg.certified.warehouse.order.status.change 推送
     */
    public function testOrderStatusChangePushNoHandle()
    {
        $pushId = TemuTools::makeUniqueJobId();
        $pushType = config('temu.common_uri.order-status-change');
        // 1. Mock Http facade 抛出超时异常
        Http::shouldReceive('timeout')->andReturnSelf();
        Http::shouldReceive('retry')->andReturnSelf();
        Http::shouldReceive('withHeaders')->andReturnSelf();
        Http::shouldReceive('post')->andThrow(new ConnectionException('timeout'));
        // 2. Mock 队列
        Queue::fake();
        // 3. 创建 TemuQueryPushErrorLog 并设置重试次数为最大值
        factory(TemuQueryPushErrorLog::class)->create([
            'push_id'     => $pushId,
            'push_type'   => $pushType,
            'retry_times' => 0,
            'request'     => ['orderStatus' => 30], // 针对状态变更推送
            'append'      => []
        ]);
        // 4. 执行 TimeOutRetry 任务
        $job = new TimeOutRetry($pushId, $pushType);
        $job->handle();
        // 5. 断言没有推送到重试队列
        Queue::assertNotPushed(TimeOutRetry::class);
    }
}
