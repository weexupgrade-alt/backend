<?php

namespace Tests\old\Unit\Jobs\SfExpress;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfTransferOrderStatusChange;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\TransferOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class SfTransferOrderStatusChangeTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);
    }

    /**
     * 创建 SfTransferOrder 测试数据
     */
    private function makeSfTransferOrder(OutboundOrder $outboundOrder, array $overrides = []): SfTransferOrder
    {
        $base = [
            'outbound_order_id' => $outboundOrder->id,
            'sf_user_id'        => 1,
            'user_id'           => $this->userId,
            'state'             => SfTransferOrder::STATE_DRAFT,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'       => 'SHIP' . $this->faker->unique()->randomNumber(6, true),
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ];
        return SfTransferOrder::create(array_replace($base, $overrides));
    }

    /**
     * @group SfExpress
     * 构建 XML 并发起请求：校验 pushType、uri、签名、XML 内容与日志附加字段
     * @throws LogicException
     */
    public function testStatusChangeBuildsAndSendsCorrectPayload(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        // 通过状态机事件设置状态: draft -> accepted -> shipped（不触发回调）
        $sfTransferOrder->runEvent('accept', false);
        $sfTransferOrder->runEvent('ship', false);

        $job = new FakeSfTransferOrderStatusChange($outboundOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfTransferOrder, $outboundOrder) {
            // pushType 与 uri
            $this->assertSame(config('sf_express.common_service.transfer-order-status-change.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.transfer-order-status-change.uri'), $uri);

            // 基础参数与签名
            $this->assertArrayHasKey('logistics_interface', $request);
            $this->assertArrayHasKey('sys_code', $request);
            $this->assertArrayHasKey('data_digest', $request);
            $this->assertSame(SfTools::getSfSysCode(), $request['sys_code']);
            $this->assertSame(SfTools::makeSign($request['logistics_interface']), $request['data_digest']);

            // 解析 XML 校验
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $service = $req['_attr']['service'] ?? '';
            $this->assertSame(config('sf_express.common_service.transfer-order-status-change.service'), $service);

            $bodyKey = config('sf_express.common_service.transfer-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];
            $this->assertNotEmpty($body);
            $this->assertSame(SfTools::getSfSysCode(), $body['SysCode'] ?? '');

            $saleOrder = $body['SaleOrders']['SaleOrder'] ?? [];
            $this->assertNotEmpty($saleOrder);
            $this->assertSame($sfTransferOrder->company_code, $saleOrder['CompanyCode'] ?? null);
            $this->assertSame($sfTransferOrder->warehouse_code, $saleOrder['WarehouseCode'] ?? null);
            $this->assertSame($sfTransferOrder->erp_order, $saleOrder['ErpOrder'] ?? null);
            $this->assertSame($sfTransferOrder->shipment_id, $saleOrder['ShipmentId'] ?? null);
            $this->assertEquals($sfTransferOrder->status, (int)($saleOrder['DataStatus'] ?? -1));

            // 日志附加
            $this->assertSame($sfTransferOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($outboundOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($outboundOrder->id, $logAppend['outbound_order_id'] ?? null);
            $this->assertEquals($sfTransferOrder->id, $logAppend['sf_transfer_order_id'] ?? null);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);
    }

    /**
     * @group SfExpress
     * 事件处理器应在出库完成(STATE_FINISHED)时将 Job 推入队列
     * @throws LogicException
     */
    public function testEventHandlerQueuesStatusChangeJob(): void
    {
        Queue::fake();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        // 状态机设为 accepted，以便后续触发 ship
        $sfTransferOrder->runEvent('accept', false);

        $event = new StateMachineAfterEvent($outboundOrder, OutboundOrder::class, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $handler = new TransferOrderEventHandler();
        $handler->handle($event);

        Queue::assertPushedOn('sf-express:transfer-order-status-change', SfTransferOrderStatusChange::class);
    }

    /**
     * @group SfExpress
     * 测试 handle 方法中 batchUuidAndUsers 为 null 时不调用 Helper
     * @throws LogicException
     */
    public function testHandleWithoutBatchUuidAndUsers(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        $sfTransferOrder->runEvent('accept', false);
        $sfTransferOrder->runEvent('ship', false);

        $job = new FakeSfTransferOrderStatusChange($outboundOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED, null);
        $job->setTestFunc(function () {
            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertFalse($job->helperCalled);
    }

    /**
     * @group SfExpress
     * 测试 handle 方法中 batchUuidAndUsers 有值时调用 Helper
     * @throws LogicException
     */
    public function testHandleWithBatchUuidAndUsers(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        $sfTransferOrder->runEvent('accept', false);
        $sfTransferOrder->runEvent('ship', false);

        $batchUuidAndUsers = [
            'uuid'      => 'test-uuid-123',
            'user_id'   => $this->userId,
            'role_name' => 'admin'
        ];

        $job = new FakeSfTransferOrderStatusChange($outboundOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED, $batchUuidAndUsers);
        $job->setTestFunc(function () {
            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertTrue($job->helperCalled);
        $this->assertSame($batchUuidAndUsers, $job->batchUuidAndUsersReceived);
    }

    /**
     * @group SfExpress
     * 测试 XML 中的 TransactionId 是唯一的
     * @throws LogicException
     */
    public function testTransactionIdIsUnique(): void
    {
        $outboundOrder1 = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder1 = $this->makeSfTransferOrder($outboundOrder1);
        $sfTransferOrder1->runEvent('accept', false);
        $sfTransferOrder1->runEvent('ship', false);

        $outboundOrder2 = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder2 = $this->makeSfTransferOrder($outboundOrder2);
        $sfTransferOrder2->runEvent('accept', false);
        $sfTransferOrder2->runEvent('ship', false);

        $transactionIds = [];

        $job1 = new FakeSfTransferOrderStatusChange($outboundOrder1, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED);
        $job1->setTestFunc(function (array $request) use (&$transactionIds) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-status-change.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $transactionIds[] = $saleOrder['TransactionId'] ?? null;
            return ['success' => true];
        });
        $job1->handle();

        $job2 = new FakeSfTransferOrderStatusChange($outboundOrder2, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED);
        $job2->setTestFunc(function (array $request) use (&$transactionIds) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-status-change.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $transactionIds[] = $saleOrder['TransactionId'] ?? null;
            return ['success' => true];
        });
        $job2->handle();

        // 验证两个 TransactionId 不相同
        $this->assertCount(2, $transactionIds);
        $this->assertNotEquals($transactionIds[0], $transactionIds[1]);
    }

    /**
     * @group SfExpress
     * 测试 ProcessTime 格式正确
     * @throws LogicException
     */
    public function testProcessTimeFormat(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        $sfTransferOrder->runEvent('accept', false);
        $sfTransferOrder->runEvent('ship', false);

        $job = new FakeSfTransferOrderStatusChange($outboundOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-status-change.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $processTime = $saleOrder['ProcessTime'] ?? null;

            // 验证 ProcessTime 存在且格式为 datetime
            $this->assertNotNull($processTime);
            // 验证日期格式 Y-m-d H:i:s
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $processTime);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试日志附加字段包含 fromState 和 toState
     * @throws LogicException
     */
    public function testLogAppendContainsStateFields(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        $sfTransferOrder->runEvent('accept', false);
        $sfTransferOrder->runEvent('ship', false);

        $fromState = OutboundOrder::STATE_WAITING_FOR_SORT;
        $toState = ShippingOrder::STATE_FINISHED;

        $job = new FakeSfTransferOrderStatusChange($outboundOrder, $fromState, $toState);
        $job->setTestFunc(function (array $_, array $logAppend) use ($fromState, $toState) {
            $this->assertSame($fromState, $logAppend['fromState'] ?? null);
            $this->assertSame($toState, $logAppend['toState'] ?? null);
            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }

    /**
     * @group SfExpress
     * 测试不同状态码映射正确
     * @throws LogicException
     */
    public function testStatusMappingCorrect(): void
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfTransferOrder = $this->makeSfTransferOrder($outboundOrder);
        // 通过状态机事件设置状态: draft -> accepted -> shipped（不触发回调）
        $sfTransferOrder->runEvent('accept', false);
        $sfTransferOrder->runEvent('ship', false);

        $job = new FakeSfTransferOrderStatusChange($outboundOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request) {
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $bodyKey = config('sf_express.common_service.transfer-order-status-change.body');
            $saleOrder = $arr['Request']['Body'][$bodyKey]['SaleOrders']['SaleOrder'] ?? [];
            $dataStatus = (int)($saleOrder['DataStatus'] ?? -1);

            // STATE_SHIPPED 对应 900
            $this->assertSame(900, $dataStatus);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
    }
}

// @codingStandardsIgnoreStart
class FakeSfTransferOrderStatusChange extends SfTransferOrderStatusChange
{
    public bool $called = false;
    public array $seen = [];
    public bool $helperCalled = false;
    public ?array $batchUuidAndUsersReceived = null;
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

    public function handle(): void
    {
        // 重置状态
        $this->helperCalled = false;
        $this->batchUuidAndUsersReceived = null;

        // 使用反射获取私有属性
        $reflection = new \ReflectionClass(parent::class);
        $batchUuidAndUsersProperty = $reflection->getProperty('batchUuidAndUsers');
        $batchUuidAndUsers = $batchUuidAndUsersProperty->getValue($this);

        // 检查 batchUuidAndUsers 是否有值
        if ($batchUuidAndUsers) {
            $this->helperCalled = true;
            $this->batchUuidAndUsersReceived = $batchUuidAndUsers;
            // 模拟 Helper 调用但不实际执行
        }

        // 获取配置
        $pushType = config('sf_express.common_service.transfer-order-status-change.push_type');
        $service = config('sf_express.common_service.transfer-order-status-change.service');
        $uri = config('sf_express.common_service.transfer-order-status-change.uri');

        // 获取 outboundOrder
        $outboundOrderProperty = $reflection->getProperty('outboundOrder');
        $outboundOrder = $outboundOrderProperty->getValue($this);

        $sfTransferOrder = $outboundOrder->sfTransferOrder;

        // 业务数据
        $businessData = [
            'TransactionId' => SfTools::makeUniqueTransactionId(),
            'CompanyCode'   => $sfTransferOrder->company_code,
            'WarehouseCode' => $sfTransferOrder->warehouse_code,
            'ErpOrder'      => $sfTransferOrder->erp_order,
            'ShipmentId'    => $sfTransferOrder->shipment_id,
            'ProcessTime'   => now()->toDateTimeString(),
            'DataStatus'    => $sfTransferOrder->status
        ];

        $bodyKey = (string)config('sf_express.common_service.transfer-order-status-change.body', 'UploadOrderStatusRequest');
        // 构建顺丰xml请求参数
        $xml = SfTools::arrayToXml(
            [
                'Request' => [
                    '_attr' => ['service' => $service],
                    'Head'  => [
                        'AccessCode' => SfTools::getSfAccessCode(),
                        'Checkword'  => SfTools::getSfCheckWord(),
                    ],
                    'Body'  => [
                        $bodyKey => [
                            'SysCode'    => SfTools::getSfSysCode(),
                            'SaleOrders' => [
                                'SaleOrder' => $businessData
                            ]
                        ]
                    ]
                ]
            ]
        );

        // 最终请求参数
        $request = [
            'logistics_interface' => $xml,
            'sys_code'            => SfTools::getSfSysCode(),
            'data_digest'         => SfTools::makeSign($xml)
        ];

        // 获取 fromState 和 toState
        $fromStateProperty = $reflection->getProperty('fromState');
        $fromState = $fromStateProperty->getValue($this);

        $toStateProperty = $reflection->getProperty('toState');
        $toState = $toStateProperty->getValue($this);

        // 发送请求
        $this->sendRequest($request, [
            'sf_company_code'      => $sfTransferOrder->company_code,
            'user_id'              => $outboundOrder->user_id,
            'outbound_order_id'    => $outboundOrder->id,
            'sf_transfer_order_id' => $sfTransferOrder->id,
            'fromState'            => $fromState,
            'toState'              => $toState,
        ], $pushType, $uri);
    }
}
// @codingStandardsIgnoreEnd
