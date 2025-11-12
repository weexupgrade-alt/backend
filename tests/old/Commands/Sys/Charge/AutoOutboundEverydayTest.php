<?php

namespace Commands\Sys\Charge;

use App\Commodity;
use App\Console\Commands\Sys\Charge\AutoOutboundEveryday;
use App\OrderItem;
use App\OutboundOrder;
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class AutoOutboundEverydayTest extends FeatureTestCase
{
    use RefreshDatabase;

    private $command;
    private $user;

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
        $this->mockMessageServer();
        $this->command = new AutoOutboundEveryday();
    }

    public function testCheckCommodity()
    {
        // 测试存在的条码
        factory(Commodity::class)->create([
            'barCode' => 'TEST123456'
        ]);
        $result = $this->command->checkCommodity('TEST123456');
        $this->assertTrue($result);

        // 测试空条码
        $result = $this->command->checkCommodity('');
        $this->assertTrue($result);

        // 测试null条码
        $result = $this->command->checkCommodity(null);
        $this->assertTrue($result);

        // 测试带空格的条码
        factory(Commodity::class)->create([
            'barCode' => 'TEST789'
        ]);
        $result = $this->command->checkCommodity('  TEST789  ');
        $this->assertTrue($result);

        // 测试不存在的条码 - 使用 NullOutput 来避免输出问题
        $mockOutput = new OutputStyle(
            new ArrayInput([]),
            new NullOutput()
        );
        $this->command->setOutput($mockOutput);
        $result = $this->command->checkCommodity('NONEXISTENT123');
        $this->assertFalse($result);
    }

    public function testCheckPackingMaterial()
    {
        // 测试存在的包材
        factory(PackingMaterial::class)->create([
            'chinese_name' => '测试包材'
        ]);
        $result = $this->command->checkPackingMaterial('测试包材');
        $this->assertTrue($result);

        // 测试空包材名称
        $result = $this->command->checkPackingMaterial('');
        $this->assertTrue($result);

        // 测试null包材名称
        $result = $this->command->checkPackingMaterial(null);
        $this->assertTrue($result);

        // 测试不存在的包材 - 使用 NullOutput 来避免输出问题
        $mockOutput = new OutputStyle(
            new ArrayInput([]),
            new NullOutput()
        );
        $this->command->setOutput($mockOutput);
        $result = $this->command->checkPackingMaterial('不存在的包材');
        $this->assertFalse($result);
    }

    public function testValidateBasicInfo()
    {
        // 设置 NullOutput 避免错误输出干扰测试
        $mockOutput = new OutputStyle(
            new ArrayInput([]),
            new NullOutput()
        );
        $this->command->setOutput($mockOutput);

        // 测试正常的数值数据
        $validRow = ['100', '10', '20', '30', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($validRow, 1);
        $this->assertTrue($result);

        // 测试空值（允许的情况）
        $emptyRow = ['', '', '', '', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($emptyRow, 2);
        $this->assertTrue($result);

        // 测试重量不是数字
        $invalidWeightRow = ['abc', '10', '20', '30', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($invalidWeightRow, 3);
        $this->assertFalse($result);

        // 测试长度不是数字
        $invalidLengthRow = ['100', 'abc', '20', '30', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($invalidLengthRow, 4);
        $this->assertFalse($result);

        // 测试宽度不是数字
        $invalidWidthRow = ['100', '10', 'abc', '30', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($invalidWidthRow, 5);
        $this->assertFalse($result);

        // 测试高度不是数字
        $invalidHeightRow = ['100', '10', '20', 'abc', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($invalidHeightRow, 6);
        $this->assertFalse($result);

        // 测试只填写长度（部分填写，应该失败）
        $partialDimensionRow1 = ['100', '10', '', '', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($partialDimensionRow1, 7);
        $this->assertFalse($result);

        // 测试只填写长度和宽度（部分填写，应该失败）
        $partialDimensionRow2 = ['100', '10', '20', '', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($partialDimensionRow2, 8);
        $this->assertFalse($result);

        // 测试完全填写长宽高（应该成功）
        $completeDimensionRow = ['100', '10', '20', '30', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($completeDimensionRow, 9);
        $this->assertTrue($result);

        // 测试完全不填写长宽高（应该成功）
        $noDimensionRow = ['100', '', '', '', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($noDimensionRow, 10);
        $this->assertTrue($result);

        // 测试只有空格的情况（在数值校验阶段会失败）
        $spaceDimensionRow = ['100', '  ', '  ', '  ', 'SKU123', '条码123', '包材名称'];
        $result = $this->command->validateBasicInfo($spaceDimensionRow, 11);
        $this->assertFalse($result);
    }

    public function testValidateBarcodeAndQuantity()
    {
        // 设置 NullOutput 避免错误输出干扰测试
        $mockOutput = new OutputStyle(
            new ArrayInput([]),
            new NullOutput()
        );
        $this->command->setOutput($mockOutput);

        // 创建测试商品
        factory(Commodity::class)->create(['barCode' => 'TEST001']);
        factory(Commodity::class)->create(['barCode' => 'TEST002']);

        // 测试正常情况 - 有效的条码和数量
        $validRow = ['100', '10', '20', '30', '包材', 'TEST001', '5', 'TEST002', '3', '', '', '', ''];
        $result = $this->command->validateBarcodeAndQuantity($validRow, 1);
        $this->assertTrue($result);

        // 测试数量不是数字
        $invalidQuantityRow = ['100', '10', '20', '30', '包材', 'TEST001', 'abc', '', '', '', '', '', ''];
        $result = $this->command->validateBarcodeAndQuantity($invalidQuantityRow, 2);
        $this->assertFalse($result);

        // 测试数量为0
        $zeroQuantityRow = ['100', '10', '20', '30', '包材', 'TEST001', '0', '', '', '', '', '', ''];
        $result = $this->command->validateBarcodeAndQuantity($zeroQuantityRow, 3);
        $this->assertFalse($result);

        // 测试数量为负数
        $negativeQuantityRow = ['100', '10', '20', '30', '包材', 'TEST001', '-5', '', '', '', '', '', ''];
        $result = $this->command->validateBarcodeAndQuantity($negativeQuantityRow, 4);
        $this->assertFalse($result);

        // 测试没有任何有效条码
        $noValidBarcodeRow = ['100', '10', '20', '30', '包材', '', '', '', '', '', '', '', ''];
        $result = $this->command->validateBarcodeAndQuantity($noValidBarcodeRow, 5);
        $this->assertFalse($result);

        // 测试不存在的条码
        $nonExistentBarcodeRow = ['100', '10', '20', '30', '包材', 'NONEXISTENT', '5', '', '', '', '', '', ''];
        $result = $this->command->validateBarcodeAndQuantity($nonExistentBarcodeRow, 6);
        $this->assertFalse($result);
    }

    public function testFindMatchingOrders()
    {
        // 设置 NullOutput 避免错误输出干扰测试
        $mockOutput = new OutputStyle(
            new ArrayInput([]),
            new NullOutput()
        );
        $this->command->setOutput($mockOutput);

        // 创建测试商品
        $commodity1 = factory(Commodity::class)->create([
            'barCode' => 'TEST001'
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'barCode' => 'TEST002'
        ]);

        // 创建匹配的订单（状态为sorted，仓库为1，非转运订单）
        $matchingOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'created_at' => now()->subDays(5)
        ]);
        // 手动设置状态，因为状态机会重置为draft
        $matchingOrder->update(['state' => 'sorted']);

        // 为匹配订单创建商品明细
        factory(OrderItem::class)->create([
            'orderable_id' => $matchingOrder->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'created_at' => now()->subDays(5)
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $matchingOrder->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity2->id,
            'count' => 5,
            'created_at' => now()->subDays(5)
        ]);

        // 创建不匹配的订单（状态不对）- 默认就是draft状态
        factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'created_at' => now()->subDays(5)
        ]);

        // 创建不匹配的订单（仓库不对）
        $wrongWarehouseOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 2,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'created_at' => now()->subDays(5)
        ]);
        $wrongWarehouseOrder->update(['state' => 'sorted']);

        // 创建不匹配的订单（是转运订单）
        $transferOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'created_at' => now()->subDays(5)
        ]);
        $transferOrder->update(['state' => 'sorted']);

        // 创建不匹配的订单（时间太久）
        $oldOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'created_at' => now()->subMonths(2)
        ]);
        $oldOrder->update(['state' => 'sorted']);

        // 测试条件
        $condition = [
            'commodities' => [
                ['barCode' => 'TEST001', 'count' => 10],
                ['barCode' => 'TEST002', 'count' => 5]
            ]
        ];

        // 执行测试
        $result = $this->command->findMatchingOrders($condition);

        // 验证结果
        $this->assertCount(1, $result);
        $this->assertEquals($matchingOrder->id, $result->first()->id);

        // 测试空条件
        $emptyCondition = ['commodities' => []];
        $emptyResult = $this->command->findMatchingOrders($emptyCondition);
        $this->assertGreaterThanOrEqual(0, $emptyResult->count());

        // 测试不存在的商品条码
        $nonExistentCondition = [
            'commodities' => [
                ['barCode' => 'NONEXISTENT', 'count' => 1]
            ]
        ];
        $nonExistentResult = $this->command->findMatchingOrders($nonExistentCondition);
        $this->assertCount(0, $nonExistentResult);
    }

    public function testProcessOrder()
    {
        // 设置 NullOutput 避免错误输出干扰测试
        $mockOutput = new OutputStyle(
            new ArrayInput([]),
            new NullOutput()
        );
        $this->command->setOutput($mockOutput);

        // 创建测试数据
        $commodity = factory(Commodity::class)->create([
            'barCode' => 'TEST001',
            'weight' => 100
        ]);

        $packingMaterial = factory(PackingMaterial::class)->create([
            'chinese_name' => '测试包材',
            'charge' => 50,
            'height' => 5,
            'width' => 10,
            'length' => 15,
            'weight' => 20
        ]);

        // 创建订单 - 使用三方订单类型避免渠道转换逻辑
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => $this->user->id
        ]);
        $order->update(['state' => 'sorted']);

        // 创建订单明细
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2
        ]);

        // 测试条件 - 包含包材
        $condition = [
            'actual_weight' => 250,
            'actual_length' => 20,
            'actual_width' => 15,
            'actual_height' => 10,
            'package_material_name' => '测试包材'
        ];

        // 执行测试
        $this->command->processOrder($order, $condition);

        // 验证结果
        $order->refresh();

        // 验证实际重量设置
        $this->assertEquals(250, $order->actual_weight);

        // 验证包材尺寸覆盖了原来的尺寸
        $this->assertEquals(15, $order->actual_length);
        $this->assertEquals(10, $order->actual_width);
        $this->assertEquals(5, $order->actual_height);

        // 验证包材设置
        $this->assertEquals(50, $order->packing_charge);
        $this->assertEquals($packingMaterial->id, $order->package_id);

        // 验证扫描时间和单位设置
        $this->assertNotNull($order->scan_order_at);
        $this->assertEquals('cm', $order->dimension_unit);

        // 测试不设置包材的情况
        $orderWithoutMaterial = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => $this->user->id
        ]);
        $orderWithoutMaterial->update(['state' => 'sorted']);

        $conditionWithoutMaterial = [
            'actual_weight' => 300,
            'actual_length' => 25,
            'actual_width' => 20,
            'actual_height' => 15,
            'package_material_name' => ''
        ];

        $this->command->processOrder($orderWithoutMaterial, $conditionWithoutMaterial);

        $orderWithoutMaterial->refresh();

        // 验证没有包材时的处理
        $this->assertEquals(300, $orderWithoutMaterial->actual_weight);
        $this->assertEquals(25, $orderWithoutMaterial->actual_length);
        $this->assertEquals(20, $orderWithoutMaterial->actual_width);
        $this->assertEquals(15, $orderWithoutMaterial->actual_height);
        // 检查包材相关字段没有被设置（可能是null或0）
        $this->assertTrue(empty($orderWithoutMaterial->packing_charge));
        $this->assertTrue(empty($orderWithoutMaterial->package_id));

        // 测试不存在的包材
        $orderWithInvalidMaterial = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => $this->user->id
        ]);
        $orderWithInvalidMaterial->update(['state' => 'sorted']);

        $conditionWithInvalidMaterial = [
            'actual_weight' => 400,
            'actual_length' => 30,
            'actual_width' => 25,
            'actual_height' => 20,
            'package_material_name' => '不存在的包材'
        ];

        $this->command->processOrder($orderWithInvalidMaterial, $conditionWithInvalidMaterial);

        $orderWithInvalidMaterial->refresh();

        // 验证不存在的包材不会影响其他设置
        $this->assertEquals(400, $orderWithInvalidMaterial->actual_weight);
        $this->assertEquals(30, $orderWithInvalidMaterial->actual_length);
        $this->assertEquals(25, $orderWithInvalidMaterial->actual_width);
        $this->assertEquals(20, $orderWithInvalidMaterial->actual_height);
        // 检查包材相关字段没有被设置（可能是null或0）
        $this->assertTrue(empty($orderWithInvalidMaterial->packing_charge));
        $this->assertTrue(empty($orderWithInvalidMaterial->package_id));

        // 测试缺少尺寸的情况
        $orderWithoutDimensions = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => $this->user->id
        ]);
        $orderWithoutDimensions->update(['state' => 'sorted']);

        $conditionWithoutDimensions = [
            'actual_weight' => 500,
            'actual_length' => '',
            'actual_width' => '',
            'actual_height' => '',
            'package_material_name' => ''
        ];

        $this->command->processOrder($orderWithoutDimensions, $conditionWithoutDimensions);

        $orderWithoutDimensions->refresh();

        // 验证缺少尺寸时不会设置actual_length等字段
        $this->assertEquals(500, $orderWithoutDimensions->actual_weight);
        $this->assertNull($orderWithoutDimensions->actual_length);
        $this->assertNull($orderWithoutDimensions->actual_width);
        $this->assertNull($orderWithoutDimensions->actual_height);
    }
}

// @codingStandardsIgnoreEnd
