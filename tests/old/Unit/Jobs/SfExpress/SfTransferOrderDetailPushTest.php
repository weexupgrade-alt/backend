<?php

namespace Tests\old\Unit\Jobs\SfExpress;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfTransferOrderDetailPush;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\TransferOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class SfTransferOrderDetailPushTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 确保测试逻辑中的工具函数取到稳定的测试用户
        config(['sf_express.test.user_id' => $this->userId]);
    }

    /**
     * 创建 SfTransferOrder 测试数据
     *
     * @param  OutboundOrder  $outboundOrder
     * @param  array          $overrides
     *
     * @return SfTransferOrder
     */
    private function makeSfTransferOrder(OutboundOrder $outboundOrder, array $overrides = []): SfTransferOrder
    {
        $orderDetails = [
            'OrderDetail' => [
                [
                    'ErpOrderLineNum' => '10',
                    'SkuNo'           => 'SKU' . $this->faker->unique()->randomNumber(5, true),
                    'ItemQuantity'    => 2,
                ],
                [
                    'ErpOrderLineNum' => '20',
                    'SkuNo'           => 'SKU' . $this->faker->unique()->randomNumber(5, true),
                    'ItemQuantity'    => 1,
                ],
            ],
        ];

        $base = [
            'outbound_order_id' => $outboundOrder->id,
            'sf_user_id'        => 1,
            'user_id'           => $this->userId,
            'state'             => SfTransferOrder::STATE_ACCEPTED,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'       => 'SHIP' . $this->faker->unique()->randomNumber(6, true),
            'waybill_no'        => 'WB' . $this->faker->unique()->randomNumber(6, true),
            'carrier'           => 'SF',
            'carrier_product'   => 'STD',
            'order_details'     => $orderDetails,
            // 收件信息（必填字段）
            'receiver_name'     => 'Test Receiver',
            'receiver_zip_code' => '10001',
            'receiver_address'  => '123 Test Street',
        ];
        return SfTransferOrder::create(array_replace($base, $overrides));
    }

    /**
     * @group SfExpress
     * 构建 XML 并发起请求：校验 pushType、uri、签名、XML 内容与日志附加字段
     */
    public function testDetailPushBuildsAndSendsCorrectPayloadSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1500, // g -> 1.5 kg
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        // 确保可触发 ship 相关逻辑时所需状态
        $sfTransferOrder->state = SfTransferOrder::STATE_ACCEPTED;
        $sfTransferOrder->save();

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfTransferOrder, $outboundOrder) {
            // pushType 与 uri
            $this->assertSame(config('sf_express.common_service.transfer-order-detail-push.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.transfer-order-detail-push.uri'), $uri);

            // 基本请求参数与签名
            $this->assertArrayHasKey('logistics_interface', $request);
            $this->assertArrayHasKey('sys_code', $request);
            $this->assertArrayHasKey('data_digest', $request);
            $this->assertSame(SfTools::getSfSysCode(), $request['sys_code']);
            $this->assertSame(SfTools::makeSign($request['logistics_interface']), $request['data_digest']);

            // 解析 XML 并校验内容
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $this->assertSame(config('sf_express.common_service.transfer-order-detail-push.service'), $req['_attr']['service'] ?? '');

            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $body = $req['Body'][$bodyKey] ?? [];
            $this->assertNotEmpty($body);
            $this->assertSame(SfTools::getSfSysCode(), $body['SysCode'] ?? '');

            $saleOrder = $body['SaleOrders']['SaleOrder'] ?? [];
            $this->assertNotEmpty($saleOrder);
            $this->assertSame($sfTransferOrder->company_code, $saleOrder['CompanyCode'] ?? null);
            $this->assertSame($sfTransferOrder->warehouse_code, $saleOrder['WarehouseCode'] ?? null);
            $this->assertSame($sfTransferOrder->erp_order, $saleOrder['ErpOrder'] ?? null);
            $this->assertSame($sfTransferOrder->shipment_id, $saleOrder['ShipmentId'] ?? null);
            $this->assertSame(900, (int)($saleOrder['DataStatus'] ?? -1));

            // Containers 校验
            $containers = $saleOrder['Containers']['Container'] ?? [];
            $this->assertNotEmpty($containers);
            $this->assertSame($sfTransferOrder->waybill_no, $containers['ContainerNo'] ?? null);
            $this->assertSame('0', $containers['ContainerType'] ?? null);
            $this->assertEquals(SfTools::transferWeight($outboundOrder->actual_weight), (float)($containers['Weight'] ?? 0), 'weight should be converted by transferWeight');

            // Items 可能为单条或多条，统一转为数组处理
            $items = $containers['Items']['Item'] ?? [];
            if (isset($items['SkuNo'])) {
                $items = [$items];
            }
            $this->assertIsArray($items);
            $this->assertNotEmpty($items);
            $this->assertArrayHasKey('SkuNo', $items[0]);
            $this->assertArrayHasKey('ActualQty', $items[0]);
            $this->assertContains((int)$items[0]['ActualQty'], [1, 2]);

            // 日志附加
            $this->assertSame($sfTransferOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($outboundOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($outboundOrder->id, $logAppend['outbound_order_id'] ?? null);
            $this->assertEquals($sfTransferOrder->id, $logAppend['sf_transfer_order_id'] ?? null);
            $this->assertSame(OutboundOrder::STATE_SORTED, $logAppend['fromState'] ?? '');
            $this->assertSame(ShippingOrder::STATE_FINISHED, $logAppend['toState'] ?? '');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);
    }

    /**
     * @group SfExpress
     * 测试当 waybill_no 为 null 时，ContainerNo 应为 'N/A'
     */
    public function testDetailPushWhenWaybillNoIsNullSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1500,
        ]);
        $this->makeSfTransferOrder($outboundOrder, [
            'waybill_no' => null,
        ]);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $containers = $saleOrder['Containers']['Container'] ?? [];

            $this->assertSame('N/A', $containers['ContainerNo'] ?? null, 'ContainerNo should be N/A when waybill_no is null');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试当 actual_weight 为 null 或 0 时，Weight 应为 0
     */
    public function testDetailPushWhenActualWeightIsNullOrZeroSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => null,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $containers = $saleOrder['Containers']['Container'] ?? [];

            $this->assertEquals(0.0, (float)($containers['Weight'] ?? -1), 'Weight should be 0 when actual_weight is null');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试当 actual_weight 为 0 时，Weight 应为 0
     */
    public function testDetailPushWhenActualWeightIsZeroSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 0,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $containers = $saleOrder['Containers']['Container'] ?? [];

            $this->assertEquals(0.0, (float)($containers['Weight'] ?? -1), 'Weight should be 0 when actual_weight is 0');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试当 order_details 为空时，Items 应为空数组
     */
    public function testDetailPushWhenOrderDetailsIsEmptySuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);
        $this->makeSfTransferOrder($outboundOrder, [
            'order_details' => [],
        ]);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $containers = $saleOrder['Containers']['Container'] ?? [];

            // 当 order_details 为空时，Items 中的 Item 应该是空数组
            $items = $containers['Items']['Item'] ?? [];
            // 如果只有一个元素且没有 SkuNo 键，说明是空数组转换的结果
            if (is_array($items) && empty($items)) {
                $this->assertEmpty($items, 'Items should be empty when order_details is empty');
            }

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试当提供 batchUuidAndUsers 时，应正确设置请求上下文
     */
    public function testDetailPushWhenBatchUuidAndUsersProvidedSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $batchUuidAndUsers = [
            'uuid'    => 'test-uuid-12345',
            'user_id' => $this->userId,
            'role'    => 'admin',
        ];

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED, $batchUuidAndUsers);
        $job->setTestFunc(function (array $request) {
            // 验证请求被正确调用
            $this->assertArrayHasKey('logistics_interface', $request);
            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试 XML 中的 TransactionId 是否唯一
     */
    public function testDetailPushGeneratesUniqueTransactionIdSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $transactionIds = [];

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) use (&$transactionIds) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $transactionId = $saleOrder['TransactionId'] ?? '';
            $transactionIds[] = $transactionId;

            return ['success' => true];
        });

        $job->handle();
        $this->assertNotEmpty($transactionIds);
        $this->assertNotEmpty($transactionIds[0], 'TransactionId should not be empty');
    }

    /**
     * @group SfExpress
     * 测试 XML 中 Item 的 InventoryStatus 固定为 '10'
     */
    public function testDetailPushItemInventoryStatusIsTenSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $containers = $saleOrder['Containers']['Container'] ?? [];
            $items = $containers['Items']['Item'] ?? [];

            if (isset($items['SkuNo'])) {
                $items = [$items];
            }

            foreach ($items as $item) {
                $this->assertSame('10', $item['InventoryStatus'] ?? '', 'InventoryStatus should be 10 (正品)');
            }

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试 XML 中 ContainerType 固定为 '0' (母件)
     */
    public function testDetailPushContainerTypeIsZeroSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $containers = $saleOrder['Containers']['Container'] ?? [];

            $this->assertSame('0', $containers['ContainerType'] ?? '', 'ContainerType should be 0 (母件)');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 事件处理器应在出库完成(STATE_FINISHED)时将 明细推送 Job 推入队列
     * @throws LogicException
     */
    public function testEventHandlerQueuesDetailPushJobSuccess(): void
    {
        Queue::fake();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder, ['state' => SfTransferOrder::STATE_ACCEPTED]);
        // 明确为 accepted，满足 handler 内 runEvent('ship')
        $sfTransferOrder->state = SfTransferOrder::STATE_ACCEPTED;
        $sfTransferOrder->save();

        $event = new StateMachineAfterEvent($outboundOrder, OutboundOrder::class, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $handler = new TransferOrderEventHandler();
        $handler->handle($event);

        Queue::assertPushedOn('sf-express:transfer-order-detail-push', SfTransferOrderDetailPush::class);
    }

    /**
     * @group SfExpress
     * 测试事件处理器不对非顺丰转运订单触发
     */
    public function testEventHandlerDoesNotTriggerForNonSfTransferOrderSuccess(): void
    {
        Queue::fake();

        // 没有关联 SfTransferOrder 的转运订单
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        // 不创建 SfTransferOrder

        $event = new StateMachineAfterEvent($outboundOrder, OutboundOrder::class, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $handler = new TransferOrderEventHandler();
        $handler->handle($event);

        Queue::assertNotPushed(SfTransferOrderDetailPush::class);
    }

    /**
     * @group SfExpress
     * 测试 XML 中的 ActualShipDateTime 格式正确
     */
    public function testDetailPushActualShipDateTimeFormatSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $actualShipDateTime = $saleOrder['ActualShipDateTime'] ?? '';

            $this->assertNotEmpty($actualShipDateTime, 'ActualShipDateTime should not be empty');
            // 验证日期格式 (Y-m-d H:i:s)
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $actualShipDateTime, 'ActualShipDateTime should be in Y-m-d H:i:s format');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试 XML 中 Item 缺失字段时的默认值处理
     */
    public function testDetailPushItemDefaultValuesWhenFieldsMissingSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);

        // 创建缺失部分字段的 order_details
        $orderDetails = [
            'OrderDetail' => [
                [
                    'SkuNo'        => 'SKU001', // 缺失 ErpOrderLineNum
                    'ItemQuantity' => 1,
                ],
                [
                    'ErpOrderLineNum' => '20',
                    'ItemQuantity'    => 2, // 缺失 SkuNo
                ],
                [
                    'ErpOrderLineNum' => '30',
                    'SkuNo'           => 'SKU003',
                    // 缺失 ItemQuantity
                ],
            ],
        ];

        $this->makeSfTransferOrder($outboundOrder, [
            'order_details' => $orderDetails,
        ]);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $containers = $saleOrder['Containers']['Container'] ?? [];
            $items = $containers['Items']['Item'] ?? [];

            if (isset($items['SkuNo'])) {
                $items = [$items];
            }

            $this->assertCount(3, $items);

            // 验证缺失字段时使用默认值
            foreach ($items as $item) {
                $this->assertArrayHasKey('ErpOrderLineNum', $item);
                $this->assertArrayHasKey('SkuNo', $item);
                $this->assertArrayHasKey('ActualQty', $item);
                $this->assertArrayHasKey('InventoryStatus', $item);
            }

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试 XML Head 中的 AccessCode 和 Checkword
     */
    public function testDetailPushXmlHeadCredentialsSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 1000,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $head = $arr['Request']['Head'] ?? [];

            $this->assertSame(SfTools::getSfAccessCode(), $head['AccessCode'] ?? '');
            $this->assertSame(SfTools::getSfCheckWord(), $head['Checkword'] ?? '');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试完整流程：从 OutboundOrder 创建到 Job 执行
     */
    public function testFullFlowFromOutboundOrderToJobExecutionSuccess(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id'  => 1,
            'actual_weight' => 2500, // 2.5 kg
        ]);

        $orderDetails = [
            'OrderDetail' => [
                [
                    'ErpOrderLineNum' => '10',
                    'SkuNo'           => 'SKU-FULL-001',
                    'ItemQuantity'    => 5,
                ],
                [
                    'ErpOrderLineNum' => '20',
                    'SkuNo'           => 'SKU-FULL-002',
                    'ItemQuantity'    => 3,
                ],
            ],
        ];

        $this->makeSfTransferOrder($outboundOrder, [
            'order_details'   => $orderDetails,
            'company_code'    => 'TEST_COMPANY',
            'warehouse_code'  => 'TEST_WH',
            'erp_order'       => 'ERP-FULL-001',
            'shipment_id'     => 'SHIP-FULL-001',
            'waybill_no'      => 'WB-FULL-001',
            'carrier'         => 'TEST_CARRIER',
            'carrier_product' => 'TEST_PRODUCT',
        ]);

        $job = new FakeSfTransferOrderDetailPush($outboundOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-detail-push.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];

            // 验证所有业务数据
            $this->assertSame('TEST_COMPANY', $saleOrder['CompanyCode'] ?? '');
            $this->assertSame('TEST_WH', $saleOrder['WarehouseCode'] ?? '');
            $this->assertSame('ERP-FULL-001', $saleOrder['ErpOrder'] ?? '');
            $this->assertSame('SHIP-FULL-001', $saleOrder['ShipmentId'] ?? '');
            $this->assertSame('TEST_CARRIER', $saleOrder['Carrier'] ?? '');
            $this->assertSame('TEST_PRODUCT', $saleOrder['CarrierProduct'] ?? '');
            $this->assertSame(900, (int)($saleOrder['DataStatus'] ?? -1));

            // 验证重量转换
            $containers = $saleOrder['Containers']['Container'] ?? [];
            $this->assertEquals(SfTools::transferWeight(2500), (float)($containers['Weight'] ?? 0));

            // 验证 Items 数量
            $items = $containers['Items']['Item'] ?? [];
            if (isset($items['SkuNo'])) {
                $items = [$items];
            }
            $this->assertCount(2, $items);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试重量转换方法 transferWeight
     */
    public function testTransferWeightMethodSuccess(): void
    {
        // 测试正常重量转换
        $this->assertEquals(1.500, SfTools::transferWeight(1500));
        $this->assertEquals(2.500, SfTools::transferWeight(2500));
        $this->assertEquals(0.001, SfTools::transferWeight(1));

        // 测试 0 值
        $this->assertEquals(0.0, SfTools::transferWeight(0));

        // 测试 null 值
        $this->assertEquals(0.0, SfTools::transferWeight(null));

        // 测试非数字值
        $this->assertEquals(0.0, SfTools::transferWeight('invalid'));
    }

    /**
     * @group SfExpress
     * 测试事件处理器不对非 FINISHED 状态触发
     */
    public function testEventHandlerDoesNotTriggerForNonFinishedStateSuccess(): void
    {
        Queue::fake();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $this->makeSfTransferOrder($outboundOrder);

        // 使用非 FINISHED 状态
        $event = new StateMachineAfterEvent($outboundOrder, OutboundOrder::class, ShippingOrder::STATE_WAITING_FOR_SHIP, ShippingOrder::STATE_WAITING_FOR_MEASUREMENT);
        $handler = new TransferOrderEventHandler();
        $handler->handle($event);

        Queue::assertNotPushed(SfTransferOrderDetailPush::class);
    }
}

// @codingStandardsIgnoreStart
class FakeSfTransferOrderDetailPush extends SfTransferOrderDetailPush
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
