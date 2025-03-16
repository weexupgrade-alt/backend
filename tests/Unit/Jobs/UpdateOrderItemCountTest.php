<?php

namespace Tests\Unit\Jobs;

use App\Jobs\UpdateOrderItemCount;
use App\OrderItem;
use App\OutboundOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;

class UpdateOrderItemCountTest extends FeatureTestCase
{
    use RefreshDatabase;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

  /**
   * 测试同一订单多次推送任务，队列中只有一个任务
   */
    public function testJobUniqueness()
    {
      // 模拟队列
        Bus::fake();

      // 创建一个订单
        $order = factory(OutboundOrder::class)->create([
        'item_count' => 0
        ]);

      // 多次分发相同的任务
        UpdateOrderItemCount::dispatch($order->id, OutboundOrder::class);
        UpdateOrderItemCount::dispatch($order->id, OutboundOrder::class);
        UpdateOrderItemCount::dispatch($order->id, OutboundOrder::class);

      // 验证只有一个任务被分发
        Bus::assertDispatched(UpdateOrderItemCount::class, 1);

      // 验证任务参数正确
        Bus::assertDispatched(UpdateOrderItemCount::class, function ($job) use ($order) {
            return $job->uniqueId() === OutboundOrder::class . '_' . $order->id;
        });
    }

  /**
   * 测试任务执行后订单的 item_count 被正确更新
   */
    public function testHandleUpdatesItemCount()
    {
      // 创建一个订单
        $order = factory(OutboundOrder::class)->create([
        'item_count' => 0
        ]);

      // 创建订单项
        $orderItem1 = factory(OrderItem::class)->create([
        'orderable_id' => $order->id,
        'orderable_type' => OutboundOrder::class,
        'count' => 3
        ]);

        $orderItem2 = factory(OrderItem::class)->create([
        'orderable_id' => $order->id,
        'orderable_type' => OutboundOrder::class,
        'count' => 5
        ]);

      // 确保初始 item_count 为 0
        $this->assertEquals(0, $order->item_count);

      // 创建并直接执行任务
        $job = new UpdateOrderItemCount($order->id, OutboundOrder::class);
        $job->handle();

      // 重新获取订单
        $order->refresh();

      // 验证 item_count 已更新为订单项总数 (3 + 5 = 8)
        $this->assertEquals(8, $order->item_count);
    }

  /**
   * 测试非出库单类型的订单不会被处理
   */
    public function testNonOutboundOrdersAreNotProcessed()
    {
      // 创建一个订单
        $order = factory(OutboundOrder::class)->create([
        'item_count' => 0
        ]);

      // 创建订单项
        factory(OrderItem::class)->make([
        'id' => 1,
        'orderable_id' => $order->id,
        'orderable_type' => OutboundOrder::class,
        'count' => 3
        ])->saveQuietly();


      // 直接检查 Job 类中的条件判断
        $job = new UpdateOrderItemCount($order->id, 'App\SomeOtherOrderType');

        $result = $job->handle();
        $this->assertNull($result);

        $order->refresh();
        $this->assertEquals(0, $order->item_count);
    }

  /**
   * 测试不存在的订单ID不会导致错误
   */
    public function testNonExistentOrderDoesNotCauseError()
    {
      // 使用一个不存在的订单ID
        $nonExistentId = 999999;

      // 创建并执行任务
        $job = new UpdateOrderItemCount($nonExistentId, OutboundOrder::class);

      // 这不应该抛出异常
        $this->assertNull($job->handle());
    }
}
