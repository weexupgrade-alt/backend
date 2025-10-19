<?php
// phpcs:ignoreFile

namespace Tests\Unit\Jobs\SfExpress;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfCustomerLabelOrderDetailPush;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\CustomerLabelOrderEventHandler;
use App\ShippingOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class SfCustomerLabelOrderDetailPushTest extends FeatureTestCase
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

    private function makeSfOrder(OutboundOrder $outboundOrder, array $overrides = []): SfCustomerLabelOrder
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
            'state'             => SfCustomerLabelOrder::STATE_ACCEPTED,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'       => 'SHIP' . $this->faker->unique()->randomNumber(6, true),
            'waybill_no'        => 'WB' . $this->faker->unique()->randomNumber(6, true),
            'carrier'           => 'SF',
            'carrier_product'   => 'STD',
            'order_details'     => $orderDetails,
            // 收件信息（非空）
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
    public function testDetailPushBuildsAndSendsCorrectPayload(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'       => $this->userId,
            'order_type'    => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id'  => 1,
            'actual_weight' => 1500, // g -> 1.5 kg
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder);
        // 确保可触发 ship 相关逻辑时所需状态
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $job = new FakeSfCustomerLabelOrderDetailPush($bulkOrder, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfOrder, $bulkOrder) {
            // pushType 与 uri
            $this->assertSame(config('sf_express.common_service.customer-label-order-detail-push.push_type'), $pushType);
            $this->assertSame(config('sf_express.common_service.customer-label-order-detail-push.uri'), $uri);

            // 基本请求参数与签名
            $this->assertArrayHasKey('logistics_interface', $request);
            $this->assertArrayHasKey('sys_code', $request);
            $this->assertArrayHasKey('data_digest', $request);
            $this->assertSame(SfTools::getSfSysCode(), $request['sys_code']);
            $this->assertSame(SfTools::makeSign($request['logistics_interface']), $request['data_digest']);

            // 解析 XML 并校验内容
            $arr = SfTools::xmlToArray($request['logistics_interface']);
            $req = $arr['Request'] ?? [];
            $this->assertSame(config('sf_express.common_service.customer-label-order-detail-push.service'), $req['_attr']['service'] ?? '');

            $bodyKey = config('sf_express.common_service.customer-label-order-detail-push.body');
            $body = $req['Body'][$bodyKey] ?? [];
            $this->assertNotEmpty($body);
            $this->assertSame(SfTools::getSfSysCode(), $body['SysCode'] ?? '');

            $saleOrder = $body['SaleOrders']['SaleOrder'] ?? [];
            $this->assertNotEmpty($saleOrder);
            $this->assertSame($sfOrder->company_code, $saleOrder['CompanyCode'] ?? null);
            $this->assertSame($sfOrder->warehouse_code, $saleOrder['WarehouseCode'] ?? null);
            $this->assertSame($sfOrder->erp_order, $saleOrder['ErpOrder'] ?? null);
            $this->assertSame($sfOrder->shipment_id, $saleOrder['ShipmentId'] ?? null);
            $this->assertSame(900, (int)($saleOrder['DataStatus'] ?? -1));

            // Containers 校验
            $containers = $saleOrder['Containers']['Container'] ?? [];
            $this->assertNotEmpty($containers);
            $this->assertSame($sfOrder->waybill_no, $containers['ContainerNo'] ?? null);
            $this->assertEquals(SfTools::transferWeight($bulkOrder->actual_weight), (float)($containers['Weight'] ?? 0), 'weight should be converted by transferWeight');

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
            $this->assertSame($sfOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($bulkOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($bulkOrder->id, $logAppend['outbound_order_id'] ?? null);
            $this->assertEquals($sfOrder->id, $logAppend['sf_customer_label_order_id'] ?? null);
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
     * 事件处理器应在出库完成(STATE_FINISHED)时将 明细推送 Job 推入队列
     * @throws LogicException
     */
    public function testEventHandlerQueuesDetailPushJob(): void
    {
        Queue::fake();

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder, ['state' => SfCustomerLabelOrder::STATE_ACCEPTED]);
        // 明确为 accepted，满足 handler 内 runEvent('ship')
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $event = new StateMachineAfterEvent($bulkOrder, OutboundOrder::class, OutboundOrder::STATE_SORTED, ShippingOrder::STATE_FINISHED);
        $handler = new CustomerLabelOrderEventHandler();
        $handler->handle($event);

        Queue::assertPushedOn('sf-express:customer-label-order-detail-push', SfCustomerLabelOrderDetailPush::class);
    }
}

// @codingStandardsIgnoreStart
class FakeSfCustomerLabelOrderDetailPush extends SfCustomerLabelOrderDetailPush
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
