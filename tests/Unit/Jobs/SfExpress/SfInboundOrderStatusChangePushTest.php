<?php

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderStatusChange;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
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
            'state'           => InboundOrder::STATE_RESERVED,
            'item_count'      => 10,
            'item_real_count' => 5,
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

        return [$inboundOrder, $sfInboundOrder, $sfCommodity];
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

        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfInboundOrder, $stockTakeId) {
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

