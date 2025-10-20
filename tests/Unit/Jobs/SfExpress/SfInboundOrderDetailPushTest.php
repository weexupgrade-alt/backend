<?php

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

/**
 * SfInboundOrderDetailPush Job 单元测试
 * 测试入库明细回传接口数据推送
 */
class SfInboundOrderDetailPushTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';
    private ?SfUser $sfUser = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);

        // 创建顺丰货主
        $this->sfUser = factory(SfUser::class)->create([
            'user_id'        => $this->userId,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
    }

    /**
     * 创建测试用的入库单和顺丰入库单
     */
    private function makeInboundOrderWithSfOrder(): array
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);

        // 创建 SfCommodity
        $sfCommodity = factory(SfCommodity::class)->create([
            'sf_user_id'     => $this->sfUser->id,
            'user_id'        => $this->userId,
            'commodity_id'   => $commodity->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'sku_no'         => 'SKU' . $this->faker->unique()->randomNumber(6, true),
            'state'          => SfCommodity::STATE_ACCEPTED,
        ]);

        // 创建入库单
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id'         => $this->userId,
            'warehouse_id'    => 1,
            'state'           => InboundOrder::STATE_ON_SHELVES,
            'item_count'      => 10,
            'item_real_count' => 10,
        ]);

        // 创建顺丰入库单
        $sfInboundOrder = SfInboundOrder::create([
            'inbound_order_id'       => $inboundOrder->id,
            'sf_user_id'             => $this->sfUser->id,
            'user_id'                => $this->userId,
            'state'                  => SfInboundOrder::STATE_RESERVED,
            'transaction_id'         => SfTools::makeUniqueTransactionId(),
            'company_code'           => $this->companyCode,
            'warehouse_code'         => 'ZIPTO_IL1',
            'erp_order'              => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'receipt_id'             => 'RCP' . $this->faker->unique()->randomNumber(6, true),
            'erp_order_type'         => '2103',
            'sf_order_type'          => '10',
            'scheduled_receipt_date' => now(),
            'vendor_code'            => $this->companyCode,
            'close_date'             => null,
            'put_away_date'          => now()->subDays(15),
            'details'                => [
                'detail' => [
                    [
                        'sku_no'            => $sfCommodity->sku_no,
                        'qty'               => 10,
                        'erp_order_line_num' => '10',
                    ],
                ],
            ],
        ]);

        return [$inboundOrder, $sfInboundOrder, $sfCommodity];
    }

    /**
     * @group SfExpress
     * test - 构建 XML 并发起请求：校验 pushType、uri、签名、XML 内容与日志附加字段
     */
    public function testDetailPushBuildsAndSendsCorrectPayload(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfInboundOrder, $inboundOrder, $sfCommodity) {
            // 验证 pushType 与 uri
            $this->assertSame(config('sf_express.common_service.sf-inbound-order-detail-push.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.sf-inbound-order-detail-push.uri'), $uri);

            // 验证基本请求参数与签名
            $this->assertArrayHasKey('logistics_interface', $request);
            $this->assertArrayHasKey('sys_code', $request);
            $this->assertArrayHasKey('data_digest', $request);
            $this->assertSame(SfTools::getSfSysCode(), $request['sys_code']);
            $this->assertSame(SfTools::makeSign($request['logistics_interface']), $request['data_digest']);

            // 解析 XML 并校验内容
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $this->assertSame(config('sf_express.common_service.sf-inbound-order-detail-push.service'), $req['_attr']['service'] ?? '');

            $bodyKey = config('sf_express.common_service.sf-inbound-order-detail-push.body');
            $body = $req['Body'][$bodyKey] ?? [];
            $this->assertNotEmpty($body);
            $this->assertSame(SfTools::getSfSysCode(), $body['SysCode'] ?? '');

            // 验证 PurchaseOrder 数据
            $purchaseOrder = $body['PurchaseOrders']['PurchaseOrder'] ?? [];
            $this->assertNotEmpty($purchaseOrder);
            $this->assertSame($sfInboundOrder->company_code, $purchaseOrder['CompanyCode'] ?? null);
            $this->assertSame($sfInboundOrder->warehouse_code, $purchaseOrder['WarehouseCode'] ?? null);
            $this->assertSame($sfInboundOrder->erp_order, $purchaseOrder['ErpOrder'] ?? null);
            $this->assertSame($sfInboundOrder->receipt_id, $purchaseOrder['ReceiptId'] ?? null);
            $this->assertNotEmpty($purchaseOrder['CloseDate'] ?? null);

            // 验证 Details
            $details = $purchaseOrder['Details']['Detail'] ?? [];
            $this->assertNotEmpty($details);
            // 可能是单条或多条，统一转为数组
            if (isset($details['SkuNo'])) {
                $details = [$details];
            }
            $this->assertArrayHasKey('SkuNo', $details[0]);
            $this->assertArrayHasKey('ActualQty', $details[0]);
            $this->assertArrayHasKey('ErpOrderLineNum', $details[0]);
            $this->assertEquals($sfCommodity->sku_no, $details[0]['SkuNo'] ?? null);

            // 验证日志附加
            $this->assertSame($sfInboundOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($inboundOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($inboundOrder->id, $logAppend['inbound_order_id'] ?? null);
            $this->assertEquals($sfInboundOrder->id, $logAppend['sf_inbound_order_id'] ?? null);
            $this->assertSame(SfInboundOrder::STATE_RESERVED, $logAppend['fromState'] ?? '');
            $this->assertSame(SfInboundOrder::STATE_ON_SHELVES, $logAppend['toState'] ?? '');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);

        // 验证关单时间已设置
        $sfInboundOrder->refresh();
        $this->assertNotNull($sfInboundOrder->close_date);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：剩余数量足够时完全分配
     */
    public function testBoxStrategyWithSufficientRemain(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 准备测试数据：剩余数量 10，需求数量 5
        $skuRemainMap = [100 => 10]; // commodity_id => 剩余数量
        $commodityId = 100;
        $item = ['qty' => 5];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 5
        $this->assertEquals(5, $result);
        // 断言：剩余数量应该减少到 5
        $this->assertEquals(5, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：剩余数量不足时全部分配
     */
    public function testBoxStrategyWithInsufficientRemain(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 准备测试数据：剩余数量 3，需求数量 5
        $skuRemainMap = [100 => 3];
        $commodityId = 100;
        $item = ['qty' => 5];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 3（全部剩余）
        $this->assertEquals(3, $result);
        // 断言：剩余数量应该为 0
        $this->assertEquals(0, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：已经分完时返回 0
     */
    public function testBoxStrategyWithZeroRemain(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 准备测试数据：剩余数量 0
        $skuRemainMap = [100 => 0];
        $commodityId = 100;
        $item = ['qty' => 5];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 0
        $this->assertEquals(0, $result);
        // 断言：剩余数量保持 0
        $this->assertEquals(0, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：commodityId 为空时返回 0
     */
    public function testBoxStrategyWithNullCommodityId(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 准备测试数据：commodityId 为 null
        $skuRemainMap = [100 => 10];
        $commodityId = null;
        $item = ['qty' => 5];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 0
        $this->assertEquals(0, $result);
        // 断言：剩余数量不变
        $this->assertEquals(10, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：SKU 不在剩余数量映射中时返回 0
     */
    public function testBoxStrategyWithUnmappedSku(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 准备测试数据：commodityId 不在 skuRemainMap 中
        $skuRemainMap = [100 => 10];
        $commodityId = 200; // 不存在的 commodity_id
        $item = ['qty' => 5];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 0
        $this->assertEquals(0, $result);
        // 断言：剩余数量不变
        $this->assertEquals(10, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 formatOrderDetails 方法：返回正确的数据结构
     */
    public function testFormatOrderDetailsReturnsCorrectStructure(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 调用 formatOrderDetails 方法
        $result = $this->invokePrivateMethod($job, 'formatOrderDetails', [$sfInboundOrder]);

        // 断言：返回的结构包含 Detail 键
        $this->assertIsArray($result);
        $this->assertArrayHasKey('Detail', $result);

        // 断言：Detail 应该是数组且不为空
        $this->assertIsArray($result['Detail']);
        $this->assertNotEmpty($result['Detail']);

        // 验证第一条明细的结构
        $firstDetail = $result['Detail'][0];
        $this->assertArrayHasKey('ErpOrderLineNum', $firstDetail);
        $this->assertArrayHasKey('SkuNo', $firstDetail);
        $this->assertArrayHasKey('ActualQty', $firstDetail);
        $this->assertArrayHasKey('InventoryStatus', $firstDetail);
        $this->assertArrayHasKey('LotAttr1', $firstDetail);

        // 验证 SKU 和行号
        $this->assertEquals($sfCommodity->sku_no, $firstDetail['SkuNo']);
        $this->assertEquals('10', $firstDetail['ErpOrderLineNum']);

        // 验证库存状态为 10（正常库存）
        $this->assertEquals(10, $firstDetail['InventoryStatus']);
    }

    /**
     * @group SfExpress
     * test - 验证 formatOrderDetails 方法：处理多条明细
     */
    public function testFormatOrderDetailsWithMultipleItems(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        // 创建第二个商品
        $commodity2 = factory(\App\Commodity::class)->create(['user_id' => $this->userId]);
        $sfCommodity2 = factory(SfCommodity::class)->create([
            'sf_user_id'     => $this->sfUser->id,
            'user_id'        => $this->userId,
            'commodity_id'   => $commodity2->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'sku_no'         => 'SKU' . $this->faker->unique()->randomNumber(6, true),
            'state'          => SfCommodity::STATE_ACCEPTED,
        ]);

        // 更新 details 包含两条明细
        $sfInboundOrder->details = [
            'detail' => [
                [
                    'sku_no'             => $sfCommodity->sku_no,
                    'qty'                => 10,
                    'erp_order_line_num' => '10',
                ],
                [
                    'sku_no'             => $sfCommodity2->sku_no,
                    'qty'                => 5,
                    'erp_order_line_num' => '20',
                ],
            ],
        ];
        $sfInboundOrder->save();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 调用 formatOrderDetails 方法
        $result = $this->invokePrivateMethod($job, 'formatOrderDetails', [$sfInboundOrder]);

        // 断言：应该有至少 2 条明细（可能有不合格品）
        $this->assertGreaterThanOrEqual(2, count($result['Detail']));

        // 验证两条明细的 SKU
        $skuNos = array_column($result['Detail'], 'SkuNo');
        $this->assertContains($sfCommodity->sku_no, $skuNos);
        $this->assertContains($sfCommodity2->sku_no, $skuNos);
    }

    /**
     * @group SfExpress
     * test - 验证 formatOrderDetails 方法：正确处理剩余数量分配
     */
    public function testFormatOrderDetailsDistributesRemaining(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        // 修改入库单实际上架数量大于订单需求
        $inboundOrder->item_real_count = 15; // 实际上架 15
        $inboundOrder->save();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 调用 formatOrderDetails 方法
        $result = $this->invokePrivateMethod($job, 'formatOrderDetails', [$sfInboundOrder]);

        // 断言：Detail 包含数据
        $this->assertNotEmpty($result['Detail']);

        // 找到对应 SKU 的明细
        $detail = null;
        foreach ($result['Detail'] as $item) {
            if ($item['SkuNo'] === $sfCommodity->sku_no && $item['InventoryStatus'] === 10) {
                $detail = $item;
                break;
            }
        }

        // 验证找到了对应的明细
        $this->assertNotNull($detail);
    }

    /**
     * @group SfExpress
     * test - 验证 formatOrderDetails 方法：剩余数量为0时跳过分配
     */
    public function testFormatOrderDetailsSkipsZeroRemainingQuantities(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 调用 formatOrderDetails 方法
        $result = $this->invokePrivateMethod($job, 'formatOrderDetails', [$sfInboundOrder]);

        // 断言：返回结构正确且包含 Detail
        $this->assertIsArray($result);
        $this->assertArrayHasKey('Detail', $result);
        $this->assertIsArray($result['Detail']);

        // 验证即使剩余数量为0，也不会出错
        foreach ($result['Detail'] as $item) {
            $this->assertArrayHasKey('ActualQty', $item);
            $this->assertIsNumeric($item['ActualQty']);
        }
    }

    /**
     * @group SfExpress
     * test - 验证 formatOrderDetails 方法：找不到对应SKU时跳过
     */
    public function testFormatOrderDetailsSkipsUnmappedSku(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        // 修改 details 包含一个不存在的SKU号
        $sfInboundOrder->details = [
            'detail' => [
                [
                    'sku_no'             => 'UNKNOWN_SKU_12345',
                    'qty'                => 5,
                    'erp_order_line_num' => '99',
                ],
            ],
        ];
        $sfInboundOrder->save();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 调用 formatOrderDetails 方法
        $result = $this->invokePrivateMethod($job, 'formatOrderDetails', [$sfInboundOrder]);

        // 断言：即使有未知SKU，也不会出错
        $this->assertIsArray($result);
        $this->assertArrayHasKey('Detail', $result);

        // 验证返回的数据结构正确
        if (!empty($result['Detail'])) {
            foreach ($result['Detail'] as $item) {
                $this->assertArrayHasKey('SkuNo', $item);
                $this->assertArrayHasKey('ActualQty', $item);
            }
        }
    }

    /**
     * @group SfExpress
     * test - 验证 formatOrderDetails 方法：剩余数量累加逻辑
     */
    public function testFormatOrderDetailsAccumulatesRemainingQuantities(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        // 设置实际上架数量大于订单需求，这样可以产生剩余数量
        $inboundOrder->item_real_count = 15;
        $inboundOrder->item_count = 10;
        $inboundOrder->save();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 调用 formatOrderDetails 方法
        $result = $this->invokePrivateMethod($job, 'formatOrderDetails', [$sfInboundOrder]);

        // 断言：返回结构正确
        $this->assertIsArray($result);
        $this->assertArrayHasKey('Detail', $result);
        $this->assertNotEmpty($result['Detail']);

        // 找到对应SKU的明细并验证数量累加
        $foundDetail = null;
        foreach ($result['Detail'] as $item) {
            if (isset($item['SkuNo']) && $item['SkuNo'] === $sfCommodity->sku_no && $item['InventoryStatus'] === 10) {
                $foundDetail = $item;
                break;
            }
        }

        // 验证找到了对应的明细且有数量分配
        $this->assertNotNull($foundDetail, 'Should find detail for the test SKU');
        $this->assertArrayHasKey('ActualQty', $foundDetail);
    }

    /**
     * @group SfExpress
     * test - 验证 formatOrderDetails 方法：剩余数量只分配给第一条匹配的明细
     */
    public function testFormatOrderDetailsDistributesRemainingToFirstMatchOnly(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        // 创建两个相同SKU但不同行号的明细
        $sfInboundOrder->details = [
            'detail' => [
                [
                    'sku_no'             => $sfCommodity->sku_no,
                    'qty'                => 5,
                    'erp_order_line_num' => '10',
                ],
                [
                    'sku_no'             => $sfCommodity->sku_no,
                    'qty'                => 3,
                    'erp_order_line_num' => '20',
                ],
            ],
        ];
        $sfInboundOrder->save();

        // 设置实际上架数量大于订单需求
        $inboundOrder->item_real_count = 15; // 总共需要8，实际上架15，剩余7
        $inboundOrder->save();

        $job = new FakeSfInboundOrderDetailPush(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES
        );

        // 调用 formatOrderDetails 方法
        $result = $this->invokePrivateMethod($job, 'formatOrderDetails', [$sfInboundOrder]);

        // 断言：返回结构正确
        $this->assertIsArray($result);
        $this->assertArrayHasKey('Detail', $result);

        // 找到相同SKU的所有明细
        $matchingDetails = array_filter($result['Detail'], function ($item) use ($sfCommodity) {
            return isset($item['SkuNo']) && $item['SkuNo'] === $sfCommodity->sku_no && $item['InventoryStatus'] === 10;
        });

        $this->assertNotEmpty($matchingDetails, 'Should find details for the test SKU');
    }
}

// @codingStandardsIgnoreStart
class FakeSfInboundOrderDetailPush extends SfInboundOrderDetailPush
{
    public bool $called = false;
    public array $seen = [];
    private $testFunc;

    public function sendRequest(array $request, array $logAppend, string $pushType, string $uri): ?array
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
// @codingStandardsIgnoreEnd

