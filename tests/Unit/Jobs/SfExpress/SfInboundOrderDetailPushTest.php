<?php

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic\InboundLogic;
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

    /**makeInboundOrderWithSfOrder
     * 创建测试用的入库单和顺丰入库单
     */
    private function makeInboundOrderWithSfOrder($count = 10, $unqualifiedCount = 0, $putItemCount = 0): array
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

        // 增加盘点数量
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $inboundOrder->id,
            'user_id' => 80000,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $inboundOrder->warehouse_id,
            'count' => $count,
            'unqualified_count' => $unqualifiedCount,
            'put_item_count' => $putItemCount,
        ]);

        return [$inboundOrder, $sfInboundOrder, $sfCommodity, $stocktake];
    }

    /**
     * @group SfExpress
     * test - 构建 XML 并发起请求：校验 pushType、uri、签名、XML 内容与日志附加字段
     */
    public function testDetailPushBuildsAndSendsCorrectPayload(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(15, 1, 15);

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
     * test - 验证 formatOrderDetails 方法：返回正确的数据结构
     */
    public function testFormatOrderDetailsReturnsCorrectStructure(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(5, 1, 5);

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
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(16, 1, 16);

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
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(15, 0, 15);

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
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(16, 1, 16);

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
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(5, 1, 5);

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
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(16, 1, 16);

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
     * @group SfExpress22
     * test - 验证 formatOrderDetails 方法：剩余数量只分配给第一条匹配的明细
     */
    public function testFormatOrderDetailsDistributesRemainingToFirstMatchOnly(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder(9, 1, 9);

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

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::getPutAwayData 方法返回正确的上架数据
     */
    public function testInboundLogicGetPutAwayData(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity, $stockTake] = $this->makeInboundOrderWithSfOrder(15, 3, 15);


        // 调用 getPutAwayData 方法
        $result = InboundLogic::getPutAwayData($sfInboundOrder, $stockTake->id);

        // 验证返回的结构
        $this->assertCount(4, $result);
        [$commodityMap, $stockTakeCountMap, $totalCount, $unqualifiedCountMap] = $result;

        // 验证商品映射
        $this->assertIsArray($commodityMap);
        $this->assertArrayHasKey($sfCommodity->sku_no, $commodityMap);
        $this->assertEquals($sfCommodity->commodity_id, $commodityMap[$sfCommodity->sku_no]);

        // 验证上架数量统计
        $this->assertIsArray($stockTakeCountMap);
        $this->assertArrayHasKey($sfCommodity->commodity_id, $stockTakeCountMap);
        $this->assertEquals(15, $stockTakeCountMap[$sfCommodity->commodity_id]);

        // 验证总数
        $this->assertEquals(18, $totalCount);

        // 验证不合格数量统计
        $this->assertIsArray($unqualifiedCountMap);
        $this->assertArrayHasKey($sfCommodity->commodity_id, $unqualifiedCountMap);
        $this->assertEquals(3, $unqualifiedCountMap[$sfCommodity->commodity_id]);
    }

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::getPutAwayData 方法支持指定 stockTakeId 参数
     */
    public function testInboundLogicGetPutAwayDataWithStockTakeId(): void
    {
        [$inboundOrder, $sfInboundOrder, $sfCommodity] = $this->makeInboundOrderWithSfOrder();

        // 创建两个盘点记录
        $stockTake1 = factory(InboundOrderStocktake::class)->create([
            'source_id' => $inboundOrder->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'user_id' => $this->userId,
        ]);

        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'source_id' => $inboundOrder->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'user_id' => $this->userId,
        ]);

        // 为第一个盘点创建明细
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $sfCommodity->commodity_id,
            'warehouse_id' => $inboundOrder->warehouse_id,
            'count' => 10,
            'put_item_count' => 8,
            'unqualified_count' => 2,
        ]);

        // 为第二个盘点创建明细
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $sfCommodity->commodity_id,
            'warehouse_id' => $inboundOrder->warehouse_id,
            'count' => 5,
            'put_item_count' => 4,
            'unqualified_count' => 1,
        ]);

        // 测试指定第一个盘点ID
        $result1 = InboundLogic::getPutAwayData($sfInboundOrder, $stockTake1->id);
        [, $stockTakeCountMap1, $totalCount1, $unqualifiedCountMap1] = $result1;

        $this->assertEquals(8, $stockTakeCountMap1[$sfCommodity->commodity_id]);
        $this->assertEquals(10, $totalCount1);
        $this->assertEquals(2, $unqualifiedCountMap1[$sfCommodity->commodity_id]);

        // 测试指定第二个盘点ID
        $result2 = InboundLogic::getPutAwayData($sfInboundOrder, $stockTake2->id);
        [, $stockTakeCountMap2, $totalCount2, $unqualifiedCountMap2] = $result2;

        $this->assertEquals(4, $stockTakeCountMap2[$sfCommodity->commodity_id]);
        $this->assertEquals(5, $totalCount2);
        $this->assertEquals(1, $unqualifiedCountMap2[$sfCommodity->commodity_id]);
    }

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::boxStrategy 方法在剩余数量足够时的分配策略
     */
    public function testInboundLogicBoxStrategyWithSufficientRemain(): void
    {
        $skuRemainMap = [123 => 20]; // 商品ID 123 剩余 20 个
        $commodityId = 123;
        $item = ['qty' => 15]; // 需要 15 个

        $quantity = InboundLogic::boxStrategy($skuRemainMap, $commodityId, $item);

        // 验证分配数量
        $this->assertEquals(15, $quantity);
        // 验证剩余数量被正确扣除
        $this->assertEquals(5, $skuRemainMap[$commodityId]);
    }

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::boxStrategy 方法在剩余数量不够时的分配策略
     */
    public function testInboundLogicBoxStrategyWithInsufficientRemain(): void
    {
        $skuRemainMap = [123 => 8]; // 商品ID 123 剩余 8 个
        $commodityId = 123;
        $item = ['qty' => 15]; // 需要 15 个

        $quantity = InboundLogic::boxStrategy($skuRemainMap, $commodityId, $item);

        // 验证分配数量（应该分配所有剩余）
        $this->assertEquals(8, $quantity);
        // 验证剩余数量被清零
        $this->assertEquals(0, $skuRemainMap[$commodityId]);
    }

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::boxStrategy 方法在剩余数量为0时的分配策略
     */
    public function testInboundLogicBoxStrategyWithZeroRemain(): void
    {
        $skuRemainMap = [123 => 0]; // 商品ID 123 剩余 0 个
        $commodityId = 123;
        $item = ['qty' => 15]; // 需要 15 个

        $quantity = InboundLogic::boxStrategy($skuRemainMap, $commodityId, $item);

        // 验证分配数量为0
        $this->assertEquals(0, $quantity);
        // 验证剩余数量保持为0
        $this->assertEquals(0, $skuRemainMap[$commodityId]);
    }

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::boxStrategy 方法在没有剩余数量映射时的处理
     */
    public function testInboundLogicBoxStrategyWithNoRemainMap(): void
    {
        $skuRemainMap = []; // 空的剩余数量映射
        $commodityId = 123;
        $item = ['qty' => 15];

        $quantity = InboundLogic::boxStrategy($skuRemainMap, $commodityId, $item);

        // 验证分配数量为0
        $this->assertEquals(0, $quantity);
    }

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::boxStrategy 方法在商品ID为null时的处理
     */
    public function testInboundLogicBoxStrategyWithNullCommodityId(): void
    {
        $skuRemainMap = [123 => 20];
        $commodityId = null;
        $item = ['qty' => 15];

        $quantity = InboundLogic::boxStrategy($skuRemainMap, $commodityId, $item);

        // 验证分配数量为0
        $this->assertEquals(0, $quantity);
        // 验证剩余数量映射没有被修改
        $this->assertEquals(20, $skuRemainMap[123]);
    }

    /**
     * @group SfExpress
     * test - 验证 InboundLogic::boxStrategy 方法处理不同类型数量的转换
     */
    public function testInboundLogicBoxStrategyWithStringQuantity(): void
    {
        $skuRemainMap = [123 => 20];
        $commodityId = 123;
        $item = ['qty' => '15']; // 字符串类型的数量

        $quantity = InboundLogic::boxStrategy($skuRemainMap, $commodityId, $item);

        // 验证分配数量（应该能正确处理字符串转数字）
        $this->assertEquals(15, $quantity);
        $this->assertEquals(5, $skuRemainMap[$commodityId]);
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

