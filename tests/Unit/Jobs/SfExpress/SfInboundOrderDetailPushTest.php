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

