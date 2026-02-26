<?php

namespace Models;

use App\Commodity;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\OutboundOrderBoxItem;
use App\OutboundOrderTempBox;
use App\OutboundOrderTempItem;
use App\PackingMaterial;
use App\User;
use App\Warehouse;
use Tests\TestCase;

class OutboundOrderTest extends TestCase
{
    protected $order;
    protected $packingMaterials = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->createTestOrder();
        $this->createPackingMaterials();
    }

    /**
     * 创建测试订单
     */
    protected function createTestOrder(): OutboundOrder
    {
        $user = User::query()->first();
        $warehouse = Warehouse::query()->first();

        $order = OutboundOrder::create([
            'orderId' => 'TEST-' . time() . '-' . rand(1000, 9999),
            'user_id' => $user->id,
            'warehouse_id' => $warehouse->id,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_WAITING_FOR_SUB_BOX,
            'sub_box_type' => 1,
            'currency' => 'USD',
        ]);

        return $order;
    }

    /**
     * 创建包材数据
     */
    protected function createPackingMaterials(): void
    {
        $materials = [
            [
                'chinese_name' => '大纸箱',
                'english_name' => 'Large Box',
                'charge' => 10,
                'length' => 60,
                'width' => 40,
                'height' => 30,
                'weight' => 100,
                'currency' => 'USD',
            ],
            [
                'chinese_name' => '中纸箱',
                'english_name' => 'Medium Box',
                'charge' => 8,
                'length' => 40,
                'width' => 30,
                'height' => 20,
                'weight' => 50,
                'currency' => 'USD',
            ],
            [
                'chinese_name' => '小纸箱',
                'english_name' => 'Small Box',
                'charge' => 5,
                'length' => 25,
                'width' => 20,
                'height' => 15,
                'weight' => 30,
                'currency' => 'USD',
            ],
        ];

        foreach ($materials as $material) {
            $this->packingMaterials[] = PackingMaterial::create($material);
        }
    }

    /**
     * 创建测试商品
     */
    protected function createCommodity(array $attributes = []): Commodity
    {
        $user = User::query()->first();

        $defaults = [
            'SKU' => rand(50000000, 99999999),
            'barCode' => str_pad(rand(0, 99999999999999), 15, '0', STR_PAD_LEFT),
            'declareEnglishName' => 'Test Product ' . rand(1000, 9999),
            'declareChineseName' => '测试产品 ' . rand(1000, 9999),
            'weight' => rand(10, 500),
            'length' => rand(5, 30),
            'width' => rand(5, 25),
            'height' => rand(3, 20),
            'user_id' => $user->id,
            'state' => 'enabled',
        ];

        return Commodity::create(array_merge($defaults, $attributes));
    }

    // ==================== 测试 subBoxes 方法 ====================

    /**
     * 测试: 空订单无法执行分箱
     */
    public function testSubBoxesWithEmptyOrder()
    {
        $order = $this->createTestOrder();

        $result = $order->subBoxes();

        $this->assertNull($result);
        $tempItems = OutboundOrderTempItem::where('order_id', $order->id)->count();
        $this->assertEquals(0, $tempItems);
    }

    /**
     * 测试: 单个商品分箱
     */
    public function testSubBoxesWithSingleItem()
    {
        $commodity = $this->createCommodity([
            'weight' => 100,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);

        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 5,
        ]);

        $this->order->sub_box_type = 1;
        $this->order->save();

        $startTime = microtime(true);
        $this->order->subBoxes();
        $duration = microtime(true) - $startTime;

        $boxes = OutboundOrderBox::where('order_id', $this->order->id)->count();
        $this->assertGreaterThan(0, $boxes, '应该生成至少一个箱子');

        echo "\n[单商品测试] 执行时间: " . number_format($duration * 1000, 2) . "ms\n";
    }

    /**
     * 测试: 多个商品分箱
     */
    public function testSubBoxesWithMultipleItems()
    {
        $commodities = [];
        for ($i = 0; $i < 10; $i++) {
            $commodities[] = $this->createCommodity([
                'weight' => rand(50, 200),
                'length' => rand(5, 20),
                'width' => rand(5, 15),
                'height' => rand(3, 10),
            ]);
        }

        foreach ($commodities as $index => $commodity) {
            $this->order->items()->create([
                'commodity_id' => $commodity->id,
                'count' => rand(5, 20),
            ]);
        }

        $this->order->sub_box_type = 1;
        $this->order->save();

        $startTime = microtime(true);
        $this->order->subBoxes();
        $duration = microtime(true) - $startTime;

        $boxes = OutboundOrderBox::where('order_id', $this->order->id)->count();
        $boxItems = OutboundOrderBoxItem::whereHas('box', function ($q) {
            $q->where('order_id', $this->order->id);
        })->count();

        $this->assertGreaterThan(0, $boxes, '应该生成箱子');
        $this->assertGreaterThan(0, $boxItems, '箱内应该有商品');

        echo "\n[多商品测试] 执行时间: " . number_format($duration * 1000, 2) . "ms, 箱子数: {$boxes}, 箱内商品数: {$boxItems}\n";
    }

    /**
     * 测试: 混合SKU分箱模式 (sub_box_type = 1)
     */
    public function testSubBoxesWithMixedSku()
    {
        $this->order->sub_box_type = 1;
        $this->order->save();

        for ($i = 0; $i < 5; $i++) {
            $commodity = $this->createCommodity([
                'weight' => rand(50, 150),
                'length' => rand(5, 15),
                'width' => rand(5, 12),
                'height' => rand(3, 8),
            ]);
            $this->order->items()->create([
                'commodity_id' => $commodity->id,
                'count' => rand(10, 30),
            ]);
        }

        $startTime = microtime(true);
        $this->order->subBoxes();
        $duration = microtime(true) - $startTime;

        $boxes = OutboundOrderBox::where('order_id', $this->order->id)->count();

        $this->assertGreaterThan(0, $boxes);

        echo "\n[混合SKU测试] 执行时间: " . number_format($duration * 1000, 2) . "ms\n";
    }

    /**
     * 测试: 单独SKU分箱模式 (sub_box_type = 0)
     */
    public function testSubBoxesWithSingleSku()
    {
        $this->order->sub_box_type = 0;
        $this->order->save();

        $commodity = $this->createCommodity([
            'weight' => 100,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);
        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 20,
        ]);

        $startTime = microtime(true);
        $this->order->subBoxes();
        $duration = microtime(true) - $startTime;

        $boxes = OutboundOrderBox::where('order_id', $this->order->id)->get();
        $totalItems = 0;
        foreach ($boxes as $box) {
            $items = $box->items()->get();
            foreach ($items as $item) {
                $totalItems += $item->count;
            }
        }

        $this->assertGreaterThan(0, $boxes->count());
        $this->assertEquals(20, $totalItems);

        echo "\n[单独SKU测试] 执行时间: " . number_format($duration * 1000, 2) . "ms, 箱子数: " . $boxes->count() . "\n";
    }

    // ==================== 测试 calFillNumber 方法 ====================

    /**
     * 测试: 计算最佳装箱数 - 大箱子能容纳
     */
    public function testCalFillNumberWithLargeBox()
    {
        $packages = [
            ['id' => 1, 'volume' => 72000, 'width' => 60, 'height' => 40, 'length' => 30],
            ['id' => 2, 'volume' => 24000, 'width' => 40, 'height' => 30, 'length' => 20],
        ];

        $item = [
            'width' => 10,
            'height' => 10,
            'length' => 10,
            'count' => 50,
        ];

        $result = $this->order->calFillNumber($packages, $item, 1, 'large');

        $this->assertArrayHasKey('total_number', $result);
        $this->assertArrayHasKey('left_height', $result);
        $this->assertGreaterThan(0, $result['total_number']);
    }

    /**
     * 测试: 计算最佳装箱数 - 商品尺寸大于箱子
     */
    public function testCalFillNumberWithLargeItem()
    {
        $packages = [
            ['id' => 1, 'volume' => 72000, 'width' => 60, 'height' => 40, 'length' => 30],
            ['id' => 1, 'volume' => 72000, 'width' => 60, 'height' => 40, 'length' => 30],
        ];

        $item = [
            'width' => 100,
            'height' => 100,
            'length' => 100,
            'count' => 5,
        ];

        $result = $this->order->calFillNumber($packages, $item, 1, 'large');

        $this->assertEquals(0, $result['total_number']);
    }

    /**
     * 测试: 计算最佳装箱数 - 6种方案选择
     */
    public function testCalFillNumberWithSixSchemes()
    {
        $packages = [
            ['id' => 1, 'volume' => 72000, 'width' => 60, 'height' => 40, 'length' => 30],
        ];

        $item = [
            'width' => 8,
            'height' => 12,
            'length' => 15,
            'count' => 100,
        ];

        $result = $this->order->calFillNumber($packages, $item, 1, 'large');

        $this->assertArrayHasKey('type', $result);
        $this->assertGreaterThan(0, $result['total_number']);
    }

    /**
     * 测试: 大箱子利用率低自动降级到中箱子
     */
    public function testCalFillNumberWithAutoDowngrade()
    {
        $packages = [
            ['id' => 1, 'volume' => 72000, 'width' => 60, 'height' => 40, 'length' => 30],
            ['id' => 2, 'volume' => 24000, 'width' => 40, 'height' => 30, 'length' => 20],
        ];

        $item = [
            'width' => 50,
            'height' => 35,
            'length' => 25,
            'count' => 1,
        ];

        $result = $this->order->calFillNumber($packages, $item, 1, 'large');

        $this->assertGreaterThan(0, $result['total_number']);
    }

    // ==================== 测试 calculatecBoxSize 方法 ====================

    /**
     * 测试: 商品能放入箱子
     */
    public function testCalculatecBoxSizeWithFits()
    {
        $boxItem = new \stdClass();
        $boxItem->width = 50;
        $boxItem->length = 50;
        $boxItem->height = 50;

        $item = [
            'width' => 30,
            'height' => 30,
            'length' => 30,
        ];

        $result = $this->order->calculatecBoxSize($boxItem, $item);

        $this->assertEquals(1, $result);
    }

    /**
     * 测试: 商品尺寸超出箱子
     */
    public function testCalculatecBoxSizeWithDoesNotFit()
    {
        $boxItem = new \stdClass();
        $boxItem->width = 30;
        $boxItem->length = 30;
        $boxItem->height = 30;

        $item = [
            'width' => 50,
            'height' => 50,
            'length' => 50,
        ];

        $result = $this->order->calculatecBoxSize($boxItem, $item);

        $this->assertEquals(0, $result);
    }

    /**
     * 测试: 商品尺寸等于箱子
     */
    public function testCalculatecBoxSizeWithEqual()
    {
        $boxItem = new \stdClass();
        $boxItem->width = 30;
        $boxItem->length = 30;
        $boxItem->height = 30;

        $item = [
            'width' => 30,
            'height' => 30,
            'length' => 30,
        ];

        $result = $this->order->calculatecBoxSize($boxItem, $item);

        $this->assertEquals(1, $result);
    }

    // ==================== 测试 noAutoSubBox 方法 ====================

    /**
     * 测试: 平均SKU数量 >= 3，需要自动分箱
     */
    public function testNoAutoSubBoxWhenAverageGte3()
    {
        $this->order->sub_box_type = 1;

        for ($i = 0; $i < 5; $i++) {
            $commodity = $this->createCommodity();
            $this->order->items()->create([
                'commodity_id' => $commodity->id,
                'count' => 20,
            ]);
        }

        $result = $this->order->noAutoSubBox();

        $this->assertFalse($result, '平均SKU数量>=3，应该需要自动分箱');
    }

    /**
     * 测试: 平均SKU数量 < 3，不需要自动分箱
     */
    public function testNoAutoSubBoxWhenAverageLt3()
    {
        for ($i = 0; $i < 10; $i++) {
            $commodity = $this->createCommodity();
            $this->order->items()->create([
                'commodity_id' => $commodity->id,
                'count' => 1,
            ]);
        }

        $result = $this->order->noAutoSubBox();

        $this->assertTrue($result, '平均SKU数量<3，应该不需要自动分箱');
    }

    // ==================== 测试 isTransfer 方法 ====================

    /**
     * 测试: 转运订单判断
     */
    public function testSubBoxesWithIsTransferSuccess()
    {
        $this->assertEquals('transfer', $this->order->order_type);
        $this->assertTrue($this->order->isTransfer());
    }

    /**
     * 测试: 大体积商品无法放入任何箱子
     */
    public function testSubBoxesWithTooLargeItems()
    {
        $this->order->sub_box_type = 1;
        $this->order->save();

        $commodity = $this->createCommodity([
            'weight' => 500,
            'length' => 100,
            'width' => 100,
            'height' => 100,
        ]);

        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 3,
        ]);

        $startTime = microtime(true);
        $this->order->subBoxes();
        $duration = microtime(true) - $startTime;

        $boxes = OutboundOrderBox::where('order_id', $this->order->id)->count();
        $tempBoxes = OutboundOrderTempBox::where('order_id', $this->order->id)
            ->where('packing_material_id', 0)
            ->count();

        echo "\n[超大商品测试]\n";
        echo "执行时间: " . number_format($duration * 1000, 2) . "ms\n";
        echo "正式箱子数: {$boxes}, 无箱容器数: {$tempBoxes}\n";

        $this->assertGreaterThan(0, $boxes + $tempBoxes, '应该生成箱子或无箱容器');
    }

    /**
     * 测试: 临时表数据清理
     */
    public function testSubBoxesWithTempTableCleanup()
    {
        $commodity = $this->createCommodity([
            'weight' => 100,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);

        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 5,
        ]);

        $this->order->sub_box_type = 1;
        $this->order->save();

        $this->order->subBoxes();

        $tempItems = OutboundOrderTempItem::where('order_id', $this->order->id)->count();
        $tempBoxes = OutboundOrderTempBox::where('order_id', $this->order->id)->count();

        $this->assertEquals(0, $tempItems, '临时商品表应该被清理');
        $this->assertEquals(0, $tempBoxes, '临时箱子表应该被清理');
    }

    /**
     * 测试: 分箱后箱子重量计算
     */
    public function testSubBoxesWithBoxWeightCalculation()
    {
        $this->order->sub_box_type = 1;
        $this->order->save();

        $commodity = $this->createCommodity([
            'weight' => 100,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);

        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 5,
        ]);

        $this->order->subBoxes();

        $box = OutboundOrderBox::where('order_id', $this->order->id)->first();

        $this->assertNotNull($box);
        $this->assertGreaterThan(0, $box->weight, '箱子重量应该大于0');
    }

    /**
     * 测试: 分箱后箱内物品明细
     */
    public function testSubBoxesWithBoxItemsDetail()
    {
        $this->order->sub_box_type = 1;
        $this->order->save();

        $commodity = $this->createCommodity([
            'weight' => 50,
            'length' => 8,
            'width' => 6,
            'height' => 4,
        ]);

        $this->order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);

        $this->order->subBoxes();

        $boxes = OutboundOrderBox::where('order_id', $this->order->id)->with('items')->get();

        $totalBoxedItems = 0;
        foreach ($boxes as $box) {
            foreach ($box->items as $item) {
                $totalBoxedItems += $item->count;
            }
        }

        $this->assertEquals(10, $totalBoxedItems, '箱内物品总数应该等于订单物品总数');
    }
}
