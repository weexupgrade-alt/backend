<?php

namespace Tests\old\Api\SfExpress;

use App\Commodity;
use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\InboundOrder;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class InboundControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $api;// 下发
    private string $cancelApi;// 取消下发
    private string $companyCode;
    private SfUser $sfUser;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 设置入库单下发接口路由
        $this->api = 'sf.inbound-order-store';
        $this->cancelApi = 'sf.inbound-order-cancel';
        $this->seed(TestingSeeder::class);
        // 设置测试用户ID
        config(['sf_express.test.user_id' => 80000]);
        $this->companyCode = 'ZMT';
        $sfUser = factory(SfUser::class)->create([
            'user_id'      => 80000,
            'company_code' => $this->companyCode,
        ]);
        $this->sfUser = $sfUser;
    }

    /**
     * 设置入库单下发结构
     *
     * @param  string  $serviceName
     * @param  array   $purchaseOrder
     *
     * @return string
     */
    private function buildData(string $serviceName, array $purchaseOrder): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    'DownloadPurchaseOrderRequest' => [
                        'PurchaseOrders' => [
                            'PurchaseOrder' => $purchaseOrder,
                        ],
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    /**
     * 设置入库单取消下发结构
     *
     * @param  string  $serviceName
     * @param  array   $Receipt
     *
     * @return string
     */
    private function buildDataCancel(string $serviceName, array $Receipt): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    'DownloadCancelReceiptRequest' => [
                        'Receipt' => $Receipt,
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    /**
     * 设置入库单下发基础结构
     */
    private function buildBaseData($SKU = null): array
    {
        return [
            'TransactionId'        => $this->faker->uuid,
            'CompanyCode'          => $this->companyCode,
            'WarehouseCode'        => 'ORDY01DC',
            'MonthlyAccount'       => '',
            'ErpOrder'             => $this->faker->uuid,
            'ErpOrderType'         => '2103',
            'ReceiptId'            => $this->faker->uuid,
            'SFOrderType'          => '10',
            'OrderDate'            => Carbon::now()->toDateTimeString(),
            'Buyer'                => '',
            'BuyerPhone'           => '',
            'TransportType'        => 1,
            'ScheduledReceiptDate' => Carbon::now()->toDateTimeString(),
            'OriginalOrderNo'      => '',
            'Note'                 => '',
            'LicensePlateNumber'   => '',
            'Driver'               => '',
            'TradePlatform'        => '',
            'TradeOrder'           => '',
            'DriverCalls'          => '',
            'UserDef1'             => '',
            'UserDef2'             => 'Y',
            'UserDef3'             => '0',
            'UserDef4'             => '',
            'UserDef5'             => '',
            'UserDef6'             => '',
            'UserDef7'             => '',
            'UserDef8'             => '',
            'Details'              => [
                'Detail' => [
                    'ErpOrderLineNum' => '1',
                    'SkuNo'           => $SKU ?? $this->faker->uuid,
                    'Qty'             => '1.00000',
                    'QtyUm'           => 'EA',
                    'Price'           => '0.00000',
                    'InventoryStatus' => '10',
                    'Lot'             => '',
                    'Note'            => '',
                    'LotAttr1'        => '',
                    'LotAttr2'        => '',
                    'LotAttr3'        => '',
                    'LotAttr4'        => '',
                    'LotAttr5'        => '',
                    'LotAttr6'        => '',
                    'UserDef1'        => '',
                    'UserDef2'        => '',
                    'UserDef3'        => '',
                    'UserDef4'        => '',
                    'UserDef5'        => '',
                    'UserDef6'        => '',
                    'UserDef7'        => '',
                    'UserDef8'        => '',
                ],
            ],
        ];
    }

    /**
     * @group SfExpress
     * 入库下发接口 - 服务名称不匹配
     */
    public function testStoreServiceNameNotMatch()
    {
        $xml = $this->buildData('error', $this->buildBaseData());
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => $this->companyCode,
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        // 断言 xml 结构
        $content = $response->getContent();
        $this->assertStringContainsString('<Response', $content);
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_SERVICE_MISMATCH['code'] . '">' . SfExpressController::ERROR_SERVICE_MISMATCH['message'] . '</Error>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - 字段验证失败
     *
     * 注意：控制器层验证已移除，验证现在在 service 层处理
     * 当验证失败时，返回的是 PART 状态和失败的 PurchaseOrder 结果，而非 Error 格式
     */
    public function testStoreFieldValidateFail()
    {
        $data = $this->buildBaseData();
        $data['CompanyCode'] = '';// 缺少必填字段
        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        // 验证现在在 service 层处理，返回的是 PurchaseOrder 失败结果
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>0</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>CompanyCode is required.</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - Detail SkuNo 验证失败（手动验证）
     *
     * 测试 service 层手动验证 Detail 字段的场景
     */
    public function testStoreDetailSkuNoValidateFail()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);

        // 构建 Detail 中 SkuNo 为空的数据
        $data = $this->buildBaseData($sfCommodity->sku_no);
        $data['Details']['Detail']['SkuNo'] = ''; // 空的 SkuNo

        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        // 验证 Detail 层手动验证的 SkuNo 检查
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        // 新的手动验证错误消息格式: Detail[0]: SkuNo is required...
        $this->assertStringContainsString('<Note>Detail[0]: SkuNo is required', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - Detail Qty 验证失败（手动验证）
     *
     * 测试 service 层手动验证 Detail Qty 字段的场景
     */
    public function testStoreDetailQtyValidateFail()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);

        // 构建 Detail 中 Qty 为负数的数据
        $data = $this->buildBaseData($sfCommodity->sku_no);
        $data['Details']['Detail']['Qty'] = -1; // 负数 Qty

        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>Detail[0]: Qty is required and must be a non-negative number.</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - Detail ErpOrderLineNum 验证失败（手动验证）
     *
     * 测试 service 层手动验证 Detail ErpOrderLineNum 字段的场景
     */
    public function testStoreDetailErpOrderLineNumValidateFail()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);

        // 构建 Detail 中 ErpOrderLineNum 为空的数据
        $data = $this->buildBaseData($sfCommodity->sku_no);
        $data['Details']['Detail']['ErpOrderLineNum'] = ''; // 空的 ErpOrderLineNum

        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>Detail[0]: ErpOrderLineNum is required and must be a string.</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - Qty 为 0 验证失败（转换为 items count 验证）
     *
     * 测试 WarehouseEntryService 手动验证 items count 的场景
     * 注意：需要通过 Detail 层验证，然后触发 boxes 验证
     */
    public function testStoreItemCountZeroValidateFail()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);

        // 构建 Qty 为 0 的数据（会被转换为 items count）
        $data = $this->buildBaseData($sfCommodity->sku_no);
        $data['Details']['Detail']['Qty'] = '0'; // Qty 为 0

        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        // 验证 WarehouseEntryService 手动验证 items count 的错误消息
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>Boxes[0].items[0]: count is required and must be at least 1.</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - ErpOrderLineNum 为非数字字符串
     *
     * 测试 WarehouseEntryService 手动验证 box_id 必须为数字的场景
     * 注意：通过 Detail 层字符串验证后，在 boxes 验证中检查数字格式
     */
    public function testStoreBoxIdNotNumericValidateFail()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);

        // 构建非数字 ErpOrderLineNum 的数据（会被转换为 box_id）
        $data = $this->buildBaseData($sfCommodity->sku_no);
        $data['Details']['Detail']['ErpOrderLineNum'] = 'abc'; // 非数字字符串

        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        // 验证 WarehouseEntryService 手动验证 box_id 必须为数字的错误消息
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>Boxes[0]: box_id is required and must be numeric.</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - 2条 - 成功
     */
    public function testStoreTwoSuccess()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $data[] = $this->buildBaseData($sfCommodity->sku_no);
        $data[] = $this->buildBaseData($sfCommodity->sku_no);
        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>2</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Message>success: 2 fail: 0</Message>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Note>success</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - 1条成功 - 1条 SKU 不存在
     */
    public function testStoreOneSuccessOneSkuNotExist()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $data[] = $this->buildBaseData($sfCommodity->sku_no);
        $data[] = $this->buildBaseData('test-sku-not-exist');
        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Message>success: 1 fail: 1</Message>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Note>success</Note>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>' . SfExpressController::ERROR_SF_SKU_NOT_FOUND['message'] . 'test-sku-not-exist</Note>', $content);

        // 检查入库单
        $SfInboundOrder = SfInboundOrder::query()->where('transaction_id', $data[0]['TransactionId'])->first();
        $inboundOrder = $SfInboundOrder->inboundOrder;
        $this->assertNotNull($inboundOrder);
        $this->assertEquals(1, $inboundOrder->item_count);
        $this->assertEquals($inboundOrder['id'], $inboundOrder->boxes[0]['entry_id']);
    }


    /**
     * @group SfExpress
     * transaction_id 重复请求
     */
    public function testStoreTransactionIdRepeat()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $data[] = $this->buildBaseData($sfCommodity->sku_no);
        $data[] = $this->buildBaseData('test-sku-not-exist');
        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        // 重复请求
        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Message>success: 1 fail: 1</Message>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Note>success</Note>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>' . SfExpressController::ERROR_SF_SKU_NOT_FOUND['message'] . 'test-sku-not-exist</Note>', $content);
    }

    /**
     * @group SfExpress
     * 模拟生成一条正确的入库单
     */
    public function storeOneSuccess(): SfInboundOrder
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $data[] = $this->buildBaseData($sfCommodity->sku_no);
        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        return SfInboundOrder::query()->where('transaction_id', $data[0]['TransactionId'])->first();
    }

    /**
     * @group SfExpress
     * 入库单取消下发成功
     */
    public function testStoreCancelSuccess()
    {
        $sfInbound = $this->storeOneSuccess();// 获取一条入库单

        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE', [
            'CompanyCode'   => $sfInbound->company_code,
            'WarehouseCode' => 'ORDY01DC',
            'OrderCode'     => $sfInbound->receipt_id,
            'ErpOrder'      => $sfInbound->erp_order,
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_CANCEL_RECEIPT_SERVICE">', $content);
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Note>success</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单取消下发 - 服务名称错误
     */
    public function testStoreCancelServiceNameError()
    {
        $sfInbound = $this->storeOneSuccess();// 获取一条入库单

        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE_ERROR', [
            'CompanyCode'   => $sfInbound->company_code,
            'WarehouseCode' => 'ORDY01DC',
            'OrderCode'     => $sfInbound->receipt_id,
            'ErpOrder'      => $sfInbound->erp_order,
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response', $content);
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_SERVICE_MISMATCH['code'] . '">' . SfExpressController::ERROR_SERVICE_MISMATCH['message'] . '</Error>', $content);
    }

    /**
     * @group SfExpress
     * 入库单取消下发 - 字段验证失败
     */
    public function testStoreCancelFieldValidateFail()
    {
        $sfInbound = $this->storeOneSuccess();// 获取一条入库单

        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE', [
            'CompanyCode'   => $sfInbound->company_code,
            'WarehouseCode' => null, // 必填字段
            'OrderCode'     => $sfInbound->receipt_id,
            'ErpOrder'      => $sfInbound->erp_order,
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_VALIDATION_FAILED['code'] . '">', $content);
    }

    /**
     * @group SfExpress
     * 入库单取消下发 - 货主不存在
     */
    public function testStoreCancelUserNotExist()
    {
        $sfInbound = $this->storeOneSuccess();// 获取一条入库单

        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE', [
            'CompanyCode'   => 'error', // 不存在的货主
            'WarehouseCode' => 'ORDY01DC',
            'OrderCode'     => $sfInbound->receipt_id,
            'ErpOrder'      => $sfInbound->erp_order,
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_CANCEL_RECEIPT_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>' . SfExpressController::ERROR_SF_USER_NOT_FOUND['message'] . '</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单取消下发 - 订单已经取消 （要求重复请求返回成功）
     */
    public function testStoreCancelOrderAlreadyCancelled()
    {
        $sfInbound = $this->storeOneSuccess();// 获取一条入库单
        $sfInbound->runEvent('cancel');
        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE', [
            'CompanyCode'   => $sfInbound->company_code,
            'WarehouseCode' => 'ORDY01DC',
            'OrderCode'     => $sfInbound->receipt_id,
            'ErpOrder'      => $sfInbound->erp_order,
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_CANCEL_RECEIPT_SERVICE">', $content);
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Note>success</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单取消下发 - 入库单不存在
     */
    public function testStoreCancelInboundOrderNotExist()
    {
        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE', [
            'CompanyCode'   => 'ZMT',
            'WarehouseCode' => 'ORDY01DC',
            'OrderCode'     => 'test',
            'ErpOrder'      => 'test',
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_CANCEL_RECEIPT_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>' . SfExpressController::ERROR_INBOUND_ORDER_NOT_FOUND['message'] . '</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单取消下发 - 至美通入库单未创建
     */
    public function testStoreCancelZmtInboundOrderNotExist()
    {
        $sfInbound = $this->storeOneSuccess();// 获取一条入库单
        // 删除至美通入库单 使其没有创建至美通入库单
        $sfInbound->inboundOrder->delete();
        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE', [
            'CompanyCode'   => $sfInbound->company_code,
            'WarehouseCode' => 'ORDY01DC',
            'OrderCode'     => $sfInbound->receipt_id,
            'ErpOrder'      => $sfInbound->erp_order,
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_CANCEL_RECEIPT_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>' . SfExpressController::ERROR_INBOUND_ORDER_NOT_CREATED['message'] . '</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单取消下发 - 订单状态不符合要求
     */
    public function testStoreCancelOrderStatusNotAllowed()
    {
        $sfInbound = $this->storeOneSuccess();// 获取一条入库单
        $sfInbound->inboundOrder->state = InboundOrder::STATE_ON_SHELVES;//修改为指定不允许取消的状态
        $sfInbound->inboundOrder->save();
        $xml = $this->buildDataCancel('DOWNLOAD_CANCEL_RECEIPT_SERVICE', [
            'CompanyCode'   => $sfInbound->company_code,
            'WarehouseCode' => 'ORDY01DC',
            'OrderCode'     => $sfInbound->receipt_id,
            'ErpOrder'      => $sfInbound->erp_order,
        ]);
        $response = $this->post(route($this->cancelApi), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response service="DOWNLOAD_CANCEL_RECEIPT_SERVICE">', $content);
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>' . Helper::trans('task-admin-warehouse-entries-delete.do-job.state-not-allowed-delete') . '</Note>', $content);
    }

    /**
     * @group SfExpress
     * 入库单下发接口 - 超过200个SKU - 走异步导入
     */
    public function testStoreMoreThan200ItemsSuccess()
    {
        // 生成一条商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 生成 SF SKU 关联的 SKU
        $sfCommodity = factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => $this->sfUser->id,
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);

        // 构建 201 个 Details
        $details = [];
        for ($i = 1; $i <= 201; $i++) {
            $details[] = [
                'ErpOrderLineNum' => (string)$i,
                'SkuNo'           => $sfCommodity->sku_no,
                'Qty'             => '1.00000',
                'QtyUm'           => 'EA',
                'Price'           => '0.00000',
                'InventoryStatus' => '10',
                'Lot'             => '',
                'Note'            => '',
                'LotAttr1'        => '',
                'LotAttr2'        => '',
                'LotAttr3'        => '',
                'LotAttr4'        => '',
                'LotAttr5'        => '',
                'LotAttr6'        => '',
                'UserDef1'        => '',
                'UserDef2'        => '',
                'UserDef3'        => '',
                'UserDef4'        => '',
                'UserDef5'        => '',
                'UserDef6'        => '',
                'UserDef7'        => '',
                'UserDef8'        => '',
            ];
        }

        $data = $this->buildBaseData();
        $data['Details']['Detail'] = $details;

        $xml = $this->buildData('DOWNLOAD_PURCHASE_ORDER_SERVICE', $data);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();

        // Assert success response
        $this->assertStringContainsString('<Response service="DOWNLOAD_PURCHASE_ORDER_SERVICE">', $content);
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);

        // Since it is async, we can check if the SfInboundOrder was created.
        $sfInboundOrder = SfInboundOrder::query()->where('receipt_id', $data['ReceiptId'])->first();
        $this->assertNotNull($sfInboundOrder);
    }
}
