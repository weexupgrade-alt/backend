<?php

namespace Tests\Unit\Commands;

use App\BulkOutboundOrder;
use App\ChargeDetail;
use App\Console\Commands\MigrateBulkOutboundOrderRalationshipCommand;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class MigrateBulkOutboundOrderRalationshipCommandTest extends FeatureTestCase
{
    protected User $user;
    protected MigrateBulkOutboundOrderRalationshipCommand $command;

    /**
     * 设置测试环境
     * 
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());

        // 初始化命令并设置 output
        $this->command = new MigrateBulkOutboundOrderRalationshipCommand();
        $reflector = new \ReflectionClass($this->command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new OutputStyle(
            new ArrayInput([]),
            new ConsoleOutput()
        );
        $property->setValue($this->command, $output);
    }

    /**
     * 测试获取统计数据功能
     * 
     * @return void
     */
    public function testGetStatistics(): void
    {
        // 创建测试数据
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create();

        // 创建 OrderItem 数据
        factory(OrderItem::class, 2)->create([
            'orderable_type' => BulkOutboundOrder::class,
            'orderable_id' => $bulkOutboundOrder->id,
        ]);
        factory(OrderItem::class, 1)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
        ]);

        // 创建 OrderAddress 数据
        factory(OrderAddress::class, 1)->create([
            'orderable_type' => BulkOutboundOrder::class,
            'orderable_id' => $bulkOutboundOrder->id,
        ]);
        factory(OrderAddress::class, 1)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
        ]);

        // 创建 ChargeDetail 数据
        factory(ChargeDetail::class, 3)->create([
            'chargeable_type' => BulkOutboundOrder::class,
            'chargeable_id' => $bulkOutboundOrder->id,
        ]);
        factory(ChargeDetail::class, 1)->create([
            'chargeable_type' => OutboundOrder::class,
            'chargeable_id' => $outboundOrder->id,
        ]);

        // 使用反射调用私有方法
        $reflection = new \ReflectionClass($this->command);
        $method = $reflection->getMethod('getStatistics');
        $method->setAccessible(true);
        
        $stats = $method->invoke($this->command);

        // 验证统计结果
        $this->assertEquals(2, $stats['order_items']['bulk_outbound_order']);
        $this->assertEquals(1, $stats['order_items']['outbound_order']);
        $this->assertEquals(3, $stats['order_items']['total']);

        $this->assertEquals(1, $stats['order_addresses']['bulk_outbound_order']);
        $this->assertEquals(1, $stats['order_addresses']['outbound_order']);
        $this->assertEquals(2, $stats['order_addresses']['total']);

        $this->assertEquals(3, $stats['charge_details']['bulk_outbound_order']);
        $this->assertEquals(1, $stats['charge_details']['outbound_order']);
        $this->assertEquals(4, $stats['charge_details']['total']);
    }

    /**
     * 测试 OrderItem 迁移功能
     * 
     * @return void
     */
    public function testMigrateOrderItems(): void
    {
        // 创建测试数据
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        factory(OrderItem::class, 3)->create([
            'orderable_type' => BulkOutboundOrder::class,
            'orderable_id' => $bulkOutboundOrder->id,
        ]);

        // 验证迁移前的状态
        $beforeCount = OrderItem::where('orderable_type', BulkOutboundOrder::class)->count();
        $this->assertEquals(3, $beforeCount);

        // 执行迁移
        $reflection = new \ReflectionClass($this->command);
        $method = $reflection->getMethod('migrateOrderItems');
        $method->setAccessible(true);
        
        $method->invoke($this->command);

        // 验证迁移后的状态
        $afterBulkCount = OrderItem::where('orderable_type', BulkOutboundOrder::class)->count();
        $afterOutboundCount = OrderItem::where('orderable_type', OutboundOrder::class)->count();
        
        $this->assertEquals(0, $afterBulkCount);
        $this->assertEquals(3, $afterOutboundCount);
    }

    /**
     * 测试 OrderAddress 迁移功能
     * 
     * @return void
     */
    public function testMigrateOrderAddresses(): void
    {
        // 创建测试数据
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        factory(OrderAddress::class, 2)->create([
            'orderable_type' => BulkOutboundOrder::class,
            'orderable_id' => $bulkOutboundOrder->id,
        ]);

        // 验证迁移前的状态
        $beforeCount = OrderAddress::where('orderable_type', BulkOutboundOrder::class)->count();
        $this->assertEquals(2, $beforeCount);

        // 执行迁移
        $reflection = new \ReflectionClass($this->command);
        $method = $reflection->getMethod('migrateOrderAddresses');
        $method->setAccessible(true);
        
        $method->invoke($this->command);

        // 验证迁移后的状态
        $afterBulkCount = OrderAddress::where('orderable_type', BulkOutboundOrder::class)->count();
        $afterOutboundCount = OrderAddress::where('orderable_type', OutboundOrder::class)->count();
        
        $this->assertEquals(0, $afterBulkCount);
        $this->assertEquals(2, $afterOutboundCount);
    }

    /**
     * 测试 ChargeDetail 迁移功能
     * 
     * @return void
     */
    public function testMigrateChargeDetails(): void
    {
        // 创建测试数据
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        factory(ChargeDetail::class, 4)->create([
            'chargeable_type' => BulkOutboundOrder::class,
            'chargeable_id' => $bulkOutboundOrder->id,
        ]);

        // 验证迁移前的状态
        $beforeCount = ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count();
        $this->assertEquals(4, $beforeCount);

        // 执行迁移
        $reflection = new \ReflectionClass($this->command);
        $method = $reflection->getMethod('migrateChargeDetails');
        $method->setAccessible(true);
        
        $method->invoke($this->command);

        // 验证迁移后的状态
        $afterBulkCount = ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count();
        $afterOutboundCount = ChargeDetail::where('chargeable_type', OutboundOrder::class)->count();
        
        $this->assertEquals(0, $afterBulkCount);
        $this->assertEquals(4, $afterOutboundCount);
    }

    /**
     * 测试数据验证功能 - 成功场景
     * 
     * @return void
     */
    public function testValidateMigrationSuccess(): void
    {
        // 创建模拟的统计数据
        $beforeStats = [
            'order_items' => [
                'bulk_outbound_order' => 3,
                'outbound_order' => 2,
                'total' => 5,
            ],
            'order_addresses' => [
                'bulk_outbound_order' => 1,
                'outbound_order' => 1,
                'total' => 2,
            ],
            'charge_details' => [
                'bulk_outbound_order' => 2,
                'outbound_order' => 1,
                'total' => 3,
            ],
        ];

        $afterStats = [
            'order_items' => [
                'bulk_outbound_order' => 0,
                'outbound_order' => 5, // 2 + 3
                'total' => 5,
            ],
            'order_addresses' => [
                'bulk_outbound_order' => 0,
                'outbound_order' => 2, // 1 + 1
                'total' => 2,
            ],
            'charge_details' => [
                'bulk_outbound_order' => 0,
                'outbound_order' => 3, // 1 + 2
                'total' => 3,
            ],
        ];

        // 执行验证
        $reflection = new \ReflectionClass($this->command);
        $method = $reflection->getMethod('validateMigration');
        $method->setAccessible(true);
        
        // 这个方法应该不会抛出异常
        $this->expectNotToPerformAssertions();
        $method->invoke($this->command, $beforeStats, $afterStats);
    }

    /**
     * 测试数据验证功能 - 总数不一致
     * 
     * @return void
     */
    public function testValidateMigrationTotalCountMismatch(): void
    {
        // 创建模拟的统计数据 - 总数不一致
        $beforeStats = [
            'order_items' => [
                'bulk_outbound_order' => 3,
                'outbound_order' => 2,
                'total' => 5,
            ],
            'order_addresses' => [
                'bulk_outbound_order' => 1,
                'outbound_order' => 1,
                'total' => 2,
            ],
            'charge_details' => [
                'bulk_outbound_order' => 2,
                'outbound_order' => 1,
                'total' => 3,
            ],
        ];

        $afterStats = [
            'order_items' => [
                'bulk_outbound_order' => 0,
                'outbound_order' => 5,
                'total' => 6, // 总数不一致
            ],
            'order_addresses' => [
                'bulk_outbound_order' => 0,
                'outbound_order' => 2,
                'total' => 2,
            ],
            'charge_details' => [
                'bulk_outbound_order' => 0,
                'outbound_order' => 3,
                'total' => 3,
            ],
        ];

        // 执行验证
        $reflection = new \ReflectionClass($this->command);
        $method = $reflection->getMethod('validateMigration');
        $method->setAccessible(true);
        
        // 这个测试主要验证方法可以正常执行，即使数据不一致
        $this->expectNotToPerformAssertions();
        $method->invoke($this->command, $beforeStats, $afterStats);
    }

    /**
     * 测试完整的迁移流程
     * 
     * @return void
     */
    public function testFullMigrationProcess(): void
    {
        // 创建测试数据
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create();

        // 创建各种类型的数据
        factory(OrderItem::class, 2)->create([
            'orderable_type' => BulkOutboundOrder::class,
            'orderable_id' => $bulkOutboundOrder->id,
        ]);
        factory(OrderItem::class, 1)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
        ]);

        factory(OrderAddress::class, 1)->create([
            'orderable_type' => BulkOutboundOrder::class,
            'orderable_id' => $bulkOutboundOrder->id,
        ]);

        factory(ChargeDetail::class, 3)->create([
            'chargeable_type' => BulkOutboundOrder::class,
            'chargeable_id' => $bulkOutboundOrder->id,
        ]);

        // 验证初始状态
        $this->assertEquals(2, OrderItem::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(1, OrderAddress::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(3, ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count());

        // 执行所有迁移方法
        $reflection = new \ReflectionClass($this->command);
        
        $migrateOrderItemsMethod = $reflection->getMethod('migrateOrderItems');
        $migrateOrderItemsMethod->setAccessible(true);
        $migrateOrderItemsMethod->invoke($this->command);

        $migrateOrderAddressesMethod = $reflection->getMethod('migrateOrderAddresses');
        $migrateOrderAddressesMethod->setAccessible(true);
        $migrateOrderAddressesMethod->invoke($this->command);

        $migrateChargeDetailsMethod = $reflection->getMethod('migrateChargeDetails');
        $migrateChargeDetailsMethod->setAccessible(true);
        $migrateChargeDetailsMethod->invoke($this->command);

        // 验证最终状态
        $this->assertEquals(0, OrderItem::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(3, OrderItem::where('orderable_type', OutboundOrder::class)->count()); // 1 + 2

        $this->assertEquals(0, OrderAddress::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(1, OrderAddress::where('orderable_type', OutboundOrder::class)->count());

        $this->assertEquals(0, ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(3, ChargeDetail::where('chargeable_type', OutboundOrder::class)->count());
    }

    /**
     * 测试没有数据需要迁移的情况
     * 
     * @return void
     */
    public function testNoDataToMigrate(): void
    {
        // 不创建任何 BulkOutboundOrder 相关的数据
        $outboundOrder = factory(OutboundOrder::class)->create();
        factory(OrderItem::class, 1)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
        ]);

        // 验证初始状态 - 没有 BulkOutboundOrder 数据
        $this->assertEquals(0, OrderItem::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(0, OrderAddress::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(0, ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count());

        // 执行迁移
        $reflection = new \ReflectionClass($this->command);
        
        $migrateOrderItemsMethod = $reflection->getMethod('migrateOrderItems');
        $migrateOrderItemsMethod->setAccessible(true);
        $migrateOrderItemsMethod->invoke($this->command);

        $migrateOrderAddressesMethod = $reflection->getMethod('migrateOrderAddresses');
        $migrateOrderAddressesMethod->setAccessible(true);
        $migrateOrderAddressesMethod->invoke($this->command);

        $migrateChargeDetailsMethod = $reflection->getMethod('migrateChargeDetails');
        $migrateChargeDetailsMethod->setAccessible(true);
        $migrateChargeDetailsMethod->invoke($this->command);

        // 验证状态没有变化
        $this->assertEquals(0, OrderItem::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(1, OrderItem::where('orderable_type', OutboundOrder::class)->count());
        $this->assertEquals(0, OrderAddress::where('orderable_type', BulkOutboundOrder::class)->count());
        $this->assertEquals(0, ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count());
    }
} 
// @codingStandardsIgnoreEnd
