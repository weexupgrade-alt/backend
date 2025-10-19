<?php
// phpcs:ignoreFile

namespace Tests\Unit\Jobs\SfExpress;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfCustomerLabelOrderStatusChange;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\ShippingOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\CustomerLabelOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class SfCustomerLabelOrderStatusChangeTest extends FeatureTestCase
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

    private function makeSfOrder(OutboundOrder $outboundOrder, array $overrides = []): SfCustomerLabelOrder
    {
        $base = [
            'outbound_order_id' => $outboundOrder->id,
            'sf_user_id'        => 1,
            'user_id'           => $this->userId,
            'state'             => SfCustomerLabelOrder::STATE_ACCEPTED,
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
        return SfCustomerLabelOrder::create(array_replace($base, $overrides));
    }

    /**
     * @group SfExpress
     * 构建 XML 并发起请求：校验 pushType、uri、签名、XML 内容与日志附加字段
     */
    public function testStatusChangeBuildsAndSendsCorrectPayload(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder);
        // 状态变为 shipped，使 DataStatus 应为 900
        $sfOrder->state = SfCustomerLabelOrder::STATE_SHIPPED;
        $sfOrder->save();

        $job = new FakeSfCustomerLabelOrderStatusChange($bulkOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfOrder, $bulkOrder) {
            // pushType 与 uri
            $this->assertSame(config('sf_express.common_service.customer-label-order-status-change.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.customer-label-order-status-change.uri'), $uri);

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
            $this->assertSame(config('sf_express.common_service.customer-label-order-status-change.service'), $service);

            $bodyKey = config('sf_express.common_service.customer-label-order-status-change.body');
            $body = $req['Body'][$bodyKey] ?? [];
            $this->assertNotEmpty($body);
            $this->assertSame(SfTools::getSfSysCode(), $body['SysCode'] ?? '');

            $saleOrder = $body['SaleOrders']['SaleOrder'] ?? [];
            $this->assertNotEmpty($saleOrder);
            $this->assertSame($sfOrder->company_code, $saleOrder['CompanyCode'] ?? null);
            $this->assertSame($sfOrder->warehouse_code, $saleOrder['WarehouseCode'] ?? null);
            $this->assertSame($sfOrder->erp_order, $saleOrder['ErpOrder'] ?? null);
            $this->assertSame($sfOrder->shipment_id, $saleOrder['ShipmentId'] ?? null);
            $this->assertEquals($sfOrder->status, (int)($saleOrder['DataStatus'] ?? -1));

            // 日志附加
            $this->assertSame($sfOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($bulkOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($bulkOrder->id, $logAppend['outbound_order_id'] ?? null);
            $this->assertEquals($sfOrder->id, $logAppend['sf_customer_label_order_id'] ?? null);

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

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder, ['state' => SfCustomerLabelOrder::STATE_ACCEPTED]);
        // 状态机会将初始状态设为 draft，因此需要显式设为 accepted 以便后续触发 ship
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $event = new StateMachineAfterEvent($bulkOrder, OutboundOrder::class, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $handler = new CustomerLabelOrderEventHandler();
        $handler->handle($event);

        Queue::assertPushedOn('sf-express:customer-label-order-status-change', SfCustomerLabelOrderStatusChange::class);
    }
}

// @codingStandardsIgnoreStart
class FakeSfCustomerLabelOrderStatusChange extends SfCustomerLabelOrderStatusChange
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

