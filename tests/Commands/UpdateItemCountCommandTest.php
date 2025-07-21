<?php

namespace Tests\Commands;

use App\Commodity;
use App\Console\Commands\UpdateItemCountCommand;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class UpdateItemCountCommandTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected $command;
    protected $output;
    protected $orderIds = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());

        // 设置命令的输出
        $this->command = new UpdateItemCountCommand();
        $reflector = new \ReflectionClass($this->command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $this->output = new OutputStyle(
            new ArrayInput([]),
            new ConsoleOutput()
        );
        $property->setValue($this->command, $this->output);
        $this->prepareMockData();
    }

    /**
     * 准备测试数据
     */
    private function prepareMockData()
    {
        // 创建测试用的商品
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'TEST-SKU-001',
            'barCode' => 'TEST-BC-001',
        ]);

        $recentDate = now()->subWeeks(2)->toDateString(); // 最近两周内的日期
        $oldDate = now()->subMonths(2)->toDateString(); // 两个月前的日期

        // 创建第一个订单：item_count为0，符合更新条件
        $order1 = factory(OutboundOrder::class)->create([
            'item_count' => 0,
            'created_at' => $recentDate,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->save();

        // 为订单1创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 3,
        ]);

        $this->orderIds[] = $order1->id;

        // 创建第二个订单：item_count已设置，不应该被更新
        $order2 = factory(OutboundOrder::class)->create([
            'item_count' => 5,
            'created_at' => $recentDate,
        ]);
        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->save();

        // 为订单2创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 5,
        ]);

        $this->orderIds[] = $order2->id;

        // 创建第三个订单：日期过旧，不应该被处理
        $order3 = factory(OutboundOrder::class)->create([
            'item_count' => 0,
            'created_at' => $oldDate,
        ]);
        $order3->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order3->save();

        // 为订单3创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order3->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 4,
        ]);

        $this->orderIds[] = $order3->id;

        // 创建第四个订单：随机状态（草稿或完成），不应该被处理
        $order4 = factory(OutboundOrder::class)->create([
            'item_count' => 0,
            'created_at' => $recentDate,
        ]);
        $randomState = collect([OutboundOrder::STATE_DRAFT, OutboundOrder::STATE_FINISHED])->random();
        $order4->state = $randomState;
        $order4->save();

        // 为订单4创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order4->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 4,
        ]);

        $this->orderIds[] = $order4->id;
    }

    /**
     * 测试UpdateItemCountCommand的handle方法
     */
    public function testHandle()
    {
        // 设置期望的行为
        $this->command->handle();

        // 断言订单的item_count已被更新
        $order1 = OutboundOrder::find($this->orderIds[0]);
        $this->assertEquals(3, $order1->item_count, '第一个订单的item_count应该被更新为3');

        // 第二个订单的item_count应该保持不变，因为item_count已经设置
        $order2 = OutboundOrder::find($this->orderIds[1]);
        $this->assertEquals(5, $order2->item_count, '第二个订单的item_count应该保持不变');

        // 第三个订单的item_count应该保持不变，因为其创建日期过旧
        $order3 = OutboundOrder::find($this->orderIds[2]);
        $this->assertEquals(0, $order3->item_count, '第三个订单的item_count应该保持不变，因为日期过旧');

        // 第四个订单的item_count应该保持不变，因为是草稿或完成状态
        $order4 = OutboundOrder::find($this->orderIds[3]);
        $this->assertEquals(0, $order4->item_count, '第四个订单的item_count应该保持不变，因为是草稿或完成状态');
    }


    /**
     * 测试撤回草稿时重置item_count
     */
    public function testCancelConfirmResetsItemCount()
    {
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'TEST-SKU-SORT',
            'barCode' => 'TEST-BC-SORT',
        ]);

        // 创建一个等待分拣的订单
        $order = factory(OutboundOrder::class)->create([
            'item_count' => 8,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->save();

        // 为订单创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 4,
        ]);

        // 验证初始状态
        $this->assertEquals(8, $order->item_count, '订单初始item_count应该为8');
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->state, '订单初始状态应该为等待分拣');

        // 执行撤回确认操作
        $order->runEvent('cancel_confirm');

        // 验证订单状态和item_count都被正确更新
        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order->state, '订单状态应该被更新为草稿');
        $this->assertEquals(0, $order->item_count, 'item_count应该被重置为0');
    }
}
// @codingStandardsIgnoreEnd
