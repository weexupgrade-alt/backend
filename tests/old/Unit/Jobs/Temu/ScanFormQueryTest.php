<?php

namespace Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\ScanFormQuery;
use App\Models\Temu\TemuQueryCustomerLabelScanForm;
use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\old\FeatureTestCase;
use Throwable;

class ScanFormQueryTest extends FeatureTestCase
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


    /**
     * 测试 ScanFormQuery 任务的 成功执行 handle 方法
     *
     * @throws Throwable
     * @throws LogicException
     */
    public function testScanFormQuery()
    {
        // 构建 TemuQueryScanForm 实例
        $temuQueryBulkScanForm = factory(TemuQueryCustomerLabelScanForm::class)->create([
            'state'      => TemuQueryCustomerLabelScanForm::STATE_CREATING,
            'batch_list' => json_encode([
                [
                    'carrierName'    => 'USPS',
                    'batchOrderNo'   => 'CW01250805894760253020434432',
                    'trackingNumber' => '9300110965600028283689',
                ],
            ]),
            'warehouse_code' => 'CA1',
        ]);
        // 创建 ScanFormQuery 实例
        $scanFormQuery = new FakeScanFormQuery($temuQueryBulkScanForm->warehouse_code, collect([$temuQueryBulkScanForm]), Helper::getCurrentRequestUUidAndUserAndRoleName());

        // 模拟 sendRequest 方法
        $scanFormQuery->setTestFunc(function ($request, $logAppend, $pushType) use ($temuQueryBulkScanForm) {
            // 断言请求参数
            $this->assertEquals('temu.certified.warehouse.waybill.scan.form.query', $pushType);
            $this->assertEquals($request['scanFormSn'], $temuQueryBulkScanForm->scan_form_sn);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);

            return [
                'success' => true,
                'data'    => [
                    'result'    => [
                        'batchList'           => [
                            [
                                'carrierName'    => 'USPS',
                                'batchOrderNo'   => 'CW01250805894760253020434432',
                                'trackingNumber' => '9300110965600028283689',
                            ],
                        ],
                        'scanFormSn'          => 'CWSF01250805894866496943874048',
                        'mailingDate'         => date('Y-m-d', Carbon::now()->timestamp),
                        'warehouseCode'       => 'CA1',
                        'scanFormNumber'      => '92750903640582000043055418',
                        'scanFormStatus'      => 10,
                        'scanFormContent'     => 'bbvnv',
                        'scanFormFailReason'  => null,
                        'mailingDateTimeZone' => 'UTC-5',
                        'scanFormContentType' => 'pdf',
                    ],
                    'success'   => true,
                    'errorMsg'  => null,
                    'errorCode' => 1000000,
                    'requestId' => 'gl-b2903619-2f84-404f-a215-94eeee72664e',
                ],
            ];
        });

        // 执行 handle 方法
        $scanFormQuery->handle();

        // 断言结果
        $this->assertDatabaseHas('temu_query_customer_label_scan_forms', [
            'id'    => $temuQueryBulkScanForm->id,
            'state' => TemuQueryCustomerLabelScanForm::STATE_CREATED,
        ]);

        $temuQueryBulkScanForm->refresh();
        $manifestId = $temuQueryBulkScanForm->manifest_id;

        // 断言有 Manifest 记录
        $this->assertDatabaseHas('manifests', [
            'id'             => $manifestId,
            'warehouse_code' => $temuQueryBulkScanForm->warehouse_code,
        ]);
    }

    /**
     * 测试没有符合条件的记录时，handle 方法应该直接返回
     *
     * @throws Throwable
     * @throws LogicException
     */
    public function testHandleWithEmptyScanForms()
    {
        $warehouseCode = 'CA1';
        // 创建 ScanFormQuery 实例
        $scanFormQuery = new FakeScanFormQuery($warehouseCode, collect([]), Helper::getCurrentRequestUUidAndUserAndRoleName());

        // 模拟 sendRequest 方法
        $scanFormQuery->setTestFunc(function ($request, $logAppend, $pushType) {
            // 这里不应该被调用，因为没有符合条件的记录
            $this->fail('sendRequest should not be called when there are no scan forms.');
        });

        // 执行 handle 方法
        $scanFormQuery->handle();

        // 断言没有调用 sendRequest 方法
        $this->assertTrue(true, 'No scan forms to process, handle method should return without calling sendRequest.');
    }


    /**
     * 测试当状态为创建中时，任务会被重新分发
     *
     * @throws LogicException
     * @throws Throwable
     */
    public function testScanFormQueryReDispatch()
    {
        Queue::fake();
        // 构建 TemuQueryScanForm 实例
        $temuQueryBulkScanForm = factory(TemuQueryCustomerLabelScanForm::class)->create([
            'state'      => TemuQueryCustomerLabelScanForm::STATE_CREATING,
            'batch_list' => json_encode([
                [
                    'carrierName'    => 'USPS',
                    'batchOrderNo'   => 'CW01250805894760253020434432',
                    'trackingNumber' => '9300110965600028283689',
                ],
            ]),
            'warehouse_code' => 'CA1',
        ]);
        // 创建 ScanFormQuery 实例
        $scanFormQuery = new FakeScanFormQuery($temuQueryBulkScanForm->warehouse_code, collect([$temuQueryBulkScanForm]), Helper::getCurrentRequestUUidAndUserAndRoleName());

        // 模拟 sendRequest 方法
        $scanFormQuery->setTestFunc(function ($request, $logAppend, $pushType) use ($temuQueryBulkScanForm) {
            // 断言请求参数
            $this->assertEquals('temu.certified.warehouse.waybill.scan.form.query', $pushType);
            $this->assertEquals($request['scanFormSn'], $temuQueryBulkScanForm->scan_form_sn);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);

            return [
                'success' => true,
                'data'    => [
                    'result'    => [
                        'batchList'           => [
                            [
                                'carrierName'    => 'USPS',
                                'batchOrderNo'   => 'CW01250805894760253020434432',
                                'trackingNumber' => '9300110965600028283689',
                            ],
                        ],
                        'scanFormSn'          => 'CWSF01250805894866496943874048',
                        'mailingDate'         => date('Y-m-d', Carbon::now()->timestamp),
                        'warehouseCode'       => 'CA1',
                        'scanFormNumber'      => '92750903640582000043055418',
                        'scanFormStatus'      => 0, // 设置为创建中状态
                        'scanFormContent'     => null,
                        'scanFormFailReason'  => null,
                        'mailingDateTimeZone' => 'UTC-5',
                        'scanFormContentType' => null,
                    ],
                    'success'   => true,
                    'errorMsg'  => null,
                    'errorCode' => 1000000,
                    'requestId' => 'gl-b2903619-2f84-404f-a215-94eeee72664e',
                ],
            ];
        });
        // 执行 handle 方法
        $scanFormQuery->handle();
        // 断言结果
        $this->assertDatabaseHas('temu_query_customer_label_scan_forms', [
            'id'    => $temuQueryBulkScanForm->id,
            'state' => TemuQueryCustomerLabelScanForm::STATE_CREATING,
        ]);
        // 断言任务被重新分发
        Queue::assertPushedOn('temu:scan-form-query', ScanFormQuery::class);
    }
}

// @codingStandardsIgnoreStart
class FakeScanFormQuery extends ScanFormQuery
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
