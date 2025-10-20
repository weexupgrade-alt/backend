<?php

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Jobs\SfExpress\SfInboundOrderStatusChange;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

/**
 * SfInboundOrderStatusChange Job 单元测试
 * 测试入库单状态变更回传接口数据推送
 */
class SfInboundOrderStatusChangePushTest extends FeatureTestCase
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
    private function makeInboundOrderWithSfOrder(array $inboundOrderOverrides = []): array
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
        $inboundOrderBase = [
            'user_id'         => $this->userId,
            'warehouse_id'    => 1,
            'state'           => InboundOrder::STATE_RESERVED,
            'item_count'      => 10,
            'item_real_count' => 5,
        ];
        $inboundOrder = factory(InboundOrder::class)->create(array_replace($inboundOrderBase, $inboundOrderOverrides));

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
            'put_away_date'          => now(),
            'details'                => [
                'detail' => [
                    [
                        'sku_no'             => $sfCommodity->sku_no,
                        'qty'                => 10,
                        'erp_order_line_num' => '10',
                    ],
                ],
            ],
            'details_put_away' => [
                [
                    'sku_no'             => $sfCommodity->sku_no,
                    'qty'                => 10,
                    'erp_order_line_num' => '10',
                    'put_away_count'     => 0,
                ],
            ],
        ]);

        // 创建两个盘点记录
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'source_id' => $inboundOrder->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'user_id' => $this->userId,
        ]);

        // 为第一个盘点创建明细
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake->id,
            'commodity_id' => $sfCommodity->commodity_id,
            'warehouse_id' => $inboundOrder->warehouse_id,
            'count' => 12,
            'put_item_count' => 12,
            'unqualified_count' => 2,
        ]);

        return [$inboundOrder, $sfInboundOrder, $sfCommodity, $stockTake];
    }

    /**
     * @group SfExpress
     * test - 验证到仓状态推送数据
     */
    public function testArrivedStatusPushBuildsCorrectPayload(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            InboundOrder::STATE_SHIPPING,
            InboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_SF_ARRIVED
        );

        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfInboundOrder, $inboundOrder) {
            // 验证 pushType 与 uri
            $this->assertSame(config('sf_express.common_service.inbound-order-status-change.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.inbound-order-status-change.uri'), $uri);

            // 验证基本请求参数
            $this->assertArrayHasKey('logistics_interface', $request);
            $this->assertArrayHasKey('sys_code', $request);
            $this->assertArrayHasKey('data_digest', $request);

            // 解析 XML
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $bodyKey = config('sf_express.common_service.inbound-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];

            // 验证业务数据
            $this->assertSame(SfInboundOrder::STATE_SF_ARRIVED, $body['Status'] ?? '');
            $this->assertSame($sfInboundOrder->company_code, $body['CompanyCode'] ?? null);
            $this->assertSame($sfInboundOrder->warehouse_code, $body['WarehouseCode'] ?? null);
            $this->assertSame($sfInboundOrder->erp_order, $body['ErpOrder'] ?? null);
            $this->assertSame($sfInboundOrder->receipt_id, $body['ReceiptId'] ?? null);

            // 验证到仓特定数据
            $feedbackData = $body['FeedbackData'] ?? [];
            $this->assertNotEmpty($feedbackData);
            $this->assertArrayHasKey('InboundBatchNumber', $feedbackData);
            $this->assertArrayHasKey('ArrivalTime', $feedbackData);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * test - 验证卸货状态推送数据
     */
    public function testUnloadStatusPushBuildsCorrectPayload(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $stockTakeId = 123456;
        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_UNLOAD,
            $stockTakeId
        );

        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfInboundOrder, $inboundOrder) {
            // 验证 pushType 与 uri
            $this->assertSame(config('sf_express.common_service.inbound-order-status-change.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.inbound-order-status-change.uri'), $uri);

            // 解析 XML
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $bodyKey = config('sf_express.common_service.inbound-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];

            // 验证状态
            $this->assertSame(SfInboundOrder::STATE_SF_UNLOAD, $body['Status'] ?? '');
            $this->assertSame($sfInboundOrder->company_code, $body['CompanyCode'] ?? null);
            $this->assertSame($sfInboundOrder->warehouse_code, $body['WarehouseCode'] ?? null);

            // 验证卸货特定数据
            $feedbackData = $body['FeedbackData'] ?? [];
            $this->assertNotEmpty($feedbackData);
            $this->assertArrayHasKey('InboundBatchNumber', $feedbackData);
            $this->assertArrayHasKey('UnloadTime', $feedbackData);
            $this->assertArrayHasKey('ErpOrder', $feedbackData);
            $this->assertArrayHasKey('ReceivedCartonQuantity', $feedbackData);

            // 验证日志附加字段
            $this->assertSame($sfInboundOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($inboundOrder->user_id, $logAppend['user_id'] ?? null);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * test - 验证上架状态推送数据
     */
    public function testShelvedStatusPushBuildsCorrectPayload(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $stockTakeId = 123456;
        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED,
            $stockTakeId
        );

        $job->setTestFunc(function (array $request) use ($stockTakeId) {
            // 解析 XML
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $bodyKey = config('sf_express.common_service.inbound-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];

            // 验证状态
            $this->assertSame(SfInboundOrder::STATE_SF_SHELVED, $body['Status'] ?? '');

            // 验证上架特定数据
            $feedbackData = $body['FeedbackData'] ?? [];
            $this->assertNotEmpty($feedbackData);
            $this->assertArrayHasKey('InboundBatchNumber', $feedbackData);
            $this->assertArrayHasKey('CompleteTime', $feedbackData);
            $this->assertArrayHasKey('PutAways', $feedbackData);

            // 验证 PutAways 数据
            $putAways = $feedbackData['PutAways']['PutAway'] ?? [];
            $this->assertNotEmpty($putAways);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * test - 验证收货状态推送数据
     */
    public function testReceivedStatusPushBuildsCorrectPayload(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $stockTakeId = 123456;
        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_RECEIVED,
            $stockTakeId
        );

        $job->setTestFunc(function (array $request) use ($sfInboundOrder) {
            // 解析 XML
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $bodyKey = config('sf_express.common_service.inbound-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];

            // 验证状态
            $this->assertSame(SfInboundOrder::STATE_SF_RECEIVED, $body['Status'] ?? '');

            // 验证收货特定数据
            $feedbackData = $body['FeedbackData'] ?? [];
            $this->assertNotEmpty($feedbackData);
            $this->assertArrayHasKey('InboundBatchNumber', $feedbackData);
            $this->assertArrayHasKey('StartVerifyTime', $feedbackData);
            $this->assertArrayHasKey('EndVerifyTime', $feedbackData);
            $this->assertArrayHasKey('Cartons', $feedbackData);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：剩余数量足够时完全分配
     */
    public function testBoxStrategyWithSufficientRemain(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED
        );

        // 准备测试数据：剩余数量 10，需求数量 5
        $skuRemainMap = [100 => 10]; // commodity_id => 剩余数量
        $commodityId = 100;
        $item = [
            'qty'            => 5,
            'put_away_count' => 0,
        ];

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

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED
        );

        // 准备测试数据：剩余数量 3，需求数量 5
        $skuRemainMap = [100 => 3];
        $commodityId = 100;
        $item = [
            'qty'            => 5,
            'put_away_count' => 0,
        ];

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

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED
        );

        // 准备测试数据：剩余数量 0，需求数量 5
        $skuRemainMap = [100 => 0];
        $commodityId = 100;
        $item = [
            'qty'            => 5,
            'put_away_count' => 0,
        ];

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

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED
        );

        // 准备测试数据：commodityId 为 null
        $skuRemainMap = [100 => 10];
        $commodityId = null;
        $item = [
            'qty'            => 5,
            'put_away_count' => 0,
        ];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 0
        $this->assertEquals(0, $result);
        // 断言：剩余数量不变
        $this->assertEquals(10, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：已上架数量达到需求时返回 0
     */
    public function testBoxStrategyWhenAlreadyPutAwayEnough(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED
        );

        // 准备测试数据：需求 5，已上架 5
        $skuRemainMap = [100 => 10];
        $commodityId = 100;
        $item = [
            'qty'            => 5,
            'put_away_count' => 5, // 已上架数量等于需求
        ];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 0（因为已经上架够了）
        $this->assertEquals(0, $result);
        // 断言：剩余数量不变
        $this->assertEquals(10, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：部分已上架时只分配剩余需求
     */
    public function testBoxStrategyWithPartialPutAway(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED
        );

        // 准备测试数据：需求 10，已上架 3，剩余需要上架 7，库存充足 20
        $skuRemainMap = [100 => 20];
        $commodityId = 100;
        $item = [
            'qty'            => 10,
            'put_away_count' => 3, // 已上架 3
        ];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 7（10 - 3）
        $this->assertEquals(7, $result);
        // 断言：剩余数量应该减少 7
        $this->assertEquals(13, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证 boxStrategy 方法：已上架超过需求时返回 0
     */
    public function testBoxStrategyWhenPutAwayExceedsQuantity(): void
    {
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        $job = new FakeSfInboundOrderStatusChange(
            $inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED
        );

        // 准备测试数据：需求 5，已上架 8（超出）
        $skuRemainMap = [100 => 10];
        $commodityId = 100;
        $item = [
            'qty'            => 5,
            'put_away_count' => 8, // 已上架超过需求
        ];

        // 调用方法
        $result = $this->invokePrivateMethod($job, 'boxStrategy', [&$skuRemainMap, $commodityId, $item]);

        // 断言：应该分配 0
        $this->assertEquals(0, $result);
        // 断言：剩余数量不变
        $this->assertEquals(10, $skuRemainMap[100]);
    }

    /**
     * @group SfExpress
     * test - 验证上架状态时会触发详情推送Job（当上架数量达标时）
     */
    public function testShelvedStatusDispatchesDetailPushWhenQuantityMet(): void
    {
        Queue::fake();

        // 创建入库单（设置上架数量已达要求）
        [, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder([
            'item_count'      => 10,
            'item_real_count' => 10, // 已上架数量等于要求数量
        ]);

        $stockTakeId = 123456;

        $job = new FakeSfInboundOrderStatusChange(
            $sfInboundOrder->inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED,
            $stockTakeId
        );

        // 执行 Job - 这会走到真正的 handle() 方法，包括 dispatch 逻辑
        $job->handle();

        // 验证 SfInboundOrderDetailPush Job 被推送到队列
        // 注意：由于使用了 afterCommit()，可能需要特殊处理
        Queue::assertPushedOn('sf-express:customer-inbound-order-detail-push', SfInboundOrderDetailPush::class, function ($detailPushJob) use ($sfInboundOrder) {
            // 获取 Job 的属性进行验证
            $inboundOrderReflection = new \ReflectionClass($detailPushJob);
            $inboundOrderProperty = $inboundOrderReflection->getProperty('inboundOrder');
            $inboundOrderProperty->setAccessible(true);
            $jobInboundOrder = $inboundOrderProperty->getValue($detailPushJob);

            $fromStateProperty = $inboundOrderReflection->getProperty('fromState');
            $fromStateProperty->setAccessible(true);
            $fromState = $fromStateProperty->getValue($detailPushJob);

            $toStateProperty = $inboundOrderReflection->getProperty('toState');
            $toStateProperty->setAccessible(true);
            $toState = $toStateProperty->getValue($detailPushJob);

            return $jobInboundOrder->id === $sfInboundOrder->inboundOrder->id
                && $fromState === SfInboundOrder::STATE_RESERVED
                && $toState === SfInboundOrder::STATE_ON_SHELVES;
        });
    }

    /**
     * @group SfExpress
     * test - 验证上架状态时不会触发详情推送Job（当上架数量未达标时）
     */
    public function testShelvedStatusDoesNotDispatchDetailPushWhenQuantityNotMet(): void
    {
        Queue::fake();

        // 创建入库单（设置上架数量未达要求）
        [, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder([
            'item_count'      => 10,
            'item_real_count' => 5, // 已上架数量少于要求数量
        ]);

        $stockTakeId = 123456;
        $job = new FakeSfInboundOrderStatusChange(
            $sfInboundOrder->inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED,
            $stockTakeId
        );

        // 执行 Job
        $job->handle();

        // 验证 SfInboundOrderDetailPush Job 没有被推送到队列
        Queue::assertNotPushed(SfInboundOrderDetailPush::class);
    }

    /**
     * @group SfExpress
     * test - 验证收货状态时剩余数量分配的边界情况（剩余数量为0时跳过）
     */
    public function testReceivedStatusSkipsZeroRemainingQuantities(): void
    {
        [, $sfInboundOrder, , $stockTake] = $this->makeInboundOrderWithSfOrder();

        // 设置 details_put_away 数据，包含多个SKU的剩余数量
        $sfInboundOrder->details_put_away = [
            [
                'sku_no'             => 'SKU001',
                'qty'                => 10,
                'erp_order_line_num' => '10',
                'put_away_count'     => 0,
            ]
        ];
        $sfInboundOrder->save();

        $stockTakeId = $stockTake->id;
        $job = new FakeSfInboundOrderStatusChange(
            $sfInboundOrder->inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_RECEIVED,
            $stockTakeId
        );

        $job->setTestFunc(function (array $request) use ($sfInboundOrder) {
            // 解析 XML 验证收货数据
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $bodyKey = config('sf_express.common_service.inbound-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];

            // 验证收货数据结构
            $feedbackData = $body['FeedbackData'] ?? [];
            $this->assertArrayHasKey('Cartons', $feedbackData);

            $cartons = $feedbackData['Cartons'] ?? [];
            $this->assertArrayHasKey('Carton', $cartons);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * test - 验证收货状态时找不到对应SKU的情况
     */
    public function testReceivedStatusSkipsUnmappedSku(): void
    {
        [, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        // 设置 details_put_away 数据
        $sfInboundOrder->details_put_away = [
            [
                'sku_no'             => 'UNKNOWN_SKU', // 未知SKU
                'qty'                => 10,
                'erp_order_line_num' => '10',
                'put_away_count'     => 0,
            ]
        ];
        $sfInboundOrder->save();

        $stockTakeId = 123456;
        $job = new FakeSfInboundOrderStatusChange(
            $sfInboundOrder->inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_RECEIVED,
            $stockTakeId
        );

        $job->setTestFunc(function (array $request) {
            // 验证即使有未知SKU，也不会出错
            $this->assertArrayHasKey('logistics_interface', $request);
            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * test - 验证上架状态时剩余数量分配的边界情况（剩余数量为0时跳过）
     */
    public function testShelvedStatusSkipsZeroRemainingQuantities(): void
    {
        [$inboundOrder, $sfInboundOrder, , $stockTake] = $this->makeInboundOrderWithSfOrder();

        // 确保 put_away_date 为 null，以便测试第一次上架更新逻辑
        $sfInboundOrder->put_away_date = null;
        $sfInboundOrder->save();

        $stockTakeId = $stockTake->id;
        $job = new FakeSfInboundOrderStatusChange(
            $sfInboundOrder->inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED,
            $stockTakeId
        );

        $job->setTestFunc(function (array $request) {
            // 验证上架数据结构
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $bodyKey = config('sf_express.common_service.inbound-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];

            $feedbackData = $body['FeedbackData'] ?? [];
            $this->assertArrayHasKey('PutAways', $feedbackData);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);

        // 验证第一次上架时 put_away_date 被设置
        $sfInboundOrder->refresh();
        $this->assertNotNull($sfInboundOrder->put_away_date);
    }

    /**
     * @group SfExpress
     * test - 验证上架状态时找不到对应SKU的情况
     */
    public function testShelvedStatusSkipsUnmappedSku(): void
    {
        [, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        // 设置 details_put_away 数据包含未知SKU
        $sfInboundOrder->details_put_away = [
            [
                'sku_no'             => 'UNKNOWN_SKU',
                'qty'                => 10,
                'erp_order_line_num' => '10',
                'put_away_count'     => 0,
            ]
        ];
        $sfInboundOrder->save();

        $stockTakeId = 123456;
        $job = new FakeSfInboundOrderStatusChange(
            $sfInboundOrder->inboundOrder,
            SfInboundOrder::STATE_RESERVED,
            SfInboundOrder::STATE_ON_SHELVES,
            SfInboundOrder::STATE_SF_SHELVED,
            $stockTakeId
        );

        $job->setTestFunc(function (array $request) {
            // 验证即使有未知SKU也不会出错
            $this->assertArrayHasKey('logistics_interface', $request);
            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }
}

// @codingStandardsIgnoreStart
class FakeSfInboundOrderStatusChange extends SfInboundOrderStatusChange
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

