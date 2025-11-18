<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\ScanFormApply;
use App\Jobs\Temu\ScanFormQuery;
use App\Manifest;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\old\FeatureTestCase;
use Throwable;

// @codingStandardsIgnoreStart
class ScanFormApplyTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private User $user;
    private Commodity $commodity;
    private TemuSkuMap $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $user = User::find($temuMap->user_id);
        $user->email_verify = true;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $sku = array_get($temuMap->skus, 0);
        $this->commodity = Commodity::where('SKU', $sku)->first();
    }

    public function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /** 测试没有符合条件的批次订单时的处理
     *
     * @throws Throwable
     */
    public function testHandleWithNoBatchOrderList()
    {
        $job = $this
            ->getMockBuilder(ScanFormApply::class)
            ->onlyMethods(['getQueryBulkBatchOrderLists', 'calculateTimeRange'])
            ->setConstructorArgs(['CA1'])
            ->getMock();

        $job
            ->expects($this->exactly(1))
            ->method('getQueryBulkBatchOrderLists')
            ->willReturn(collect());

        $job
            ->expects($this->exactly(1))
            ->method('calculateTimeRange');

        $job->handle();
        $this->assertTrue(true);
    }

    /**
     * 测试生成manifest任务时，是否有加入队列
     *
     * @throws LogicException
     * @throws Throwable
     */
    public function testHasSeeScanFormApplyQueue()
    {
        $warehouse = factory(Warehouse::class)->create();
        Queue::fake();
        Manifest::createManifests($warehouse->id);
        Queue::assertPushedOn('temu:scan-form-apply', ScanFormApply::class);
    }

    /**
     * @throws Throwable
     * 测试申请ScanForm成功
     */
    public function testScanFormApplySuccess()
    {
        // 模拟队列
        Queue::fake();
        $batchOrder = factory(TemuQueryCustomerLabelBatchOrder::class)->create(
            [
                'user_id'                  => $this->user->id,
                'cw_custom_code'           => $this->user->id,
                'cw_provider_code'         => 'ZIPTO',
                'cw_provider_name'         => '至美通',
                'platform'                 => 'Temu',
                'cw_warehouse_code'        => 'CA1',
                'cw_warehouse_region_code' => 'US',
                'logistics_product_list'   => '[]', // 物流产品列表为空
                'batch_order_no'           => 'CW01250730892566503806140416', // 批次订单号
                'estimated_delivery_time'  => 1755575999, // 预计送达时间
                'estimated_shipping_time'  => 1754972999, // 预计发货时间
                'order_list'               => '[{"qty": 2, "orderSn": "211-10221263281272453", "cwSkuCode": "XDT40-Gold-R"}]', // 订单列表
                'create_order_ts'          => 1754353317, // 创建订单时间
                'carrier_name'             => 'USPS',
                'tracking_number'          => '9334610965600004946845',
                'shipping_label'           => '',
                'img_type'                 => 'pdf',
                'img_rotate_degree'        => null,
                'carrier_service'          => 'USPS Ground Advantage',
                'cw_access_token'          => 'bd4ccf66c61b69806e0ebe1e544d7e58',
                'cw_app_key'               => '87d5b23b02c5bc5c29d8b25403eddbe3',
                'interface_type'           => 'bg.certified.warehouse.order.createWithLabel',
                'source_app_key'           => 'b6817d656d6cd7777cacc44fa',
                'target_app_key'           => $this->faker->word(),
                'scene_id'                 => '57464976',
                'created_at'               => Carbon::now()->toDateTimeString(),
                'updated_at'               => Carbon::now('Asia/Shanghai'),
                'deleted_at'               => null,
                'origin_tracking_number'   => '9334610965600004946845',
            ]
        );
        $batchOrder->state = TemuQueryCustomerLabelBatchOrder::STATE_SORTED;
        $batchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create([
            'user_id'             => $this->user->id,
            'has_apply_scan_form' => false, // 初始状态未申请ScanForm
            'bulk_batch_id'       => $batchOrder->id, // 关联批次订单ID
            'created_at'          => Carbon::now()->toDateTimeString(),
            'updated_at'          => Carbon::now()->toDateTimeString(),
            'deleted_at'          => null,
            'batch_order_no'      => $batchOrder->batch_order_no, // 关联批次订单号
        ]);
        $batchOrderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_SORTED;

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'              => $this->user->id,
            'order_type'           => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'scan_order_at'        => Carbon::now()->toDateTimeString(), // 确保订单已扫描
            'shipping_channel_key' => '',
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkCommodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkOrder->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count'        => 1,
        ]);
        $bulkOrder->items()->create([
            'commodity_id' => $bulkCommodity2->id,
            'count'        => 1,
        ]);

        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $batchOrderList->save();

        // 记录初始状态，用于后续断言
        $initialHasApplyScanForm = $batchOrderList->has_apply_scan_form;

        // 创建模拟的ScanFormApply实例
        $instance = new FakeScanFormApply($batchOrder->cw_warehouse_code, Helper::getCurrentRequestUUidAndUserAndRoleName());

        // 设置测试函数，并返回模拟的成功响应
        $instance->setTestFunc(function ($request, $logAppend, $pushType) use ($batchOrderList) {
            // 测试参数验证
            $this->assertEquals('temu.certified.warehouse.waybill.scan.form.apply', $pushType);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertContains($batchOrderList->batch_order_no, $request['batchList']);

            // 返回模拟的成功响应
            return [
                'success' => true,
                'data'    => [
                    'result' => [
                        'scanFormRequestSuccess' => [
                            [
                                'scanFormSn' => 'CWSF' . time(),
                                'batchList'  => [
                                    [
                                        "carrierName"    => "USPS",
                                        "batchOrderNo"   => $batchOrderList->batch_order_no,
                                        "trackingNumber" => "9334610965600004946845"
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ];
        });

        // 执行作业
        $instance->handle();

        // 断言数据库记录被更新
        $updatedBatchOrderList = TemuQueryCustomerLabelBatchOrderList::find($batchOrderList->id);
        // @codingStandardsIgnoreStart
        $this->assertTrue($updatedBatchOrderList->has_apply_scan_form, '批次订单状态应该被更新为已申请ScanForm');
        $this->assertNotEquals($initialHasApplyScanForm, $updatedBatchOrderList->has_apply_scan_form, '批次订单状态应该被更改');

        // 断言ScanFormQuery任务被分发
        Queue::assertPushedOn('temu:scan-form-query', ScanFormQuery::class);
    }
}

class FakeScanFormApply extends ScanFormApply
{
    private $testFunc;

    /**
     * 重写sendRequest方法，校验传参
     */
    public function sendRequest(array $request, array $logAppend, string $pushType): ?array
    {
        if (is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType);
        }
        return null;
    }

    public function setTestFunc($func)
    {
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd
