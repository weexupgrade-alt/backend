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

        // 创建两个订单：一个是item_count为0的，一个是item_count已经设置的
        $futureDate = '2025-05-20'; // 确保日期大于2025-05-10

        // 创建第一个订单：item_count为0
        $order1 = factory(OutboundOrder::class)->create([
            'item_count' => 0,
            'created_at' => $futureDate,
        ]);

        // 为订单1创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 3,
        ]);

        $this->orderIds[] = $order1->id;

        // 创建第二个订单：item_count已设置
        $order2 = factory(OutboundOrder::class)->create([
            'item_count' => 5,
            'created_at' => $futureDate,
        ]);

        // 为订单2创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 5,
        ]);

        $this->orderIds[] = $order2->id;

        // 创建第三个订单：日期早于2025-05-10，不应该被处理
        $order3 = factory(OutboundOrder::class)->create([
            'item_count' => 0,
            'created_at' => '2025-05-01',
        ]);

        // 为订单3创建商品项
        factory(OrderItem::class)->create([
            'orderable_id' => $order3->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 4,
        ]);

        $this->orderIds[] = $order3->id;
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

        // 第三个订单的item_count应该保持不变，因为其创建日期早于2025-05-10
        $order3 = OutboundOrder::find($this->orderIds[2]);
        $this->assertEquals(0, $order3->item_count, '第三个订单的item_count应该保持不变');
    }
}
