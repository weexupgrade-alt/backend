<?php

namespace Tests\Api\SfExpress;

use App\Commodity;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfUser;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Mockery;

class CustomerLabelOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $companyCode;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 使用测试用户ID，确保中间件能鉴权
        config(['sf_express.test.user_id' => 80000]);
        $this->companyCode = 'ZMT';
        // 创建测试顺丰用户（供 CompanyCode 校验）
        factory(SfUser::class)->create([
            'user_id'        => 80000,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
    }

    private function buildOrderCreateXml(string $serviceName, array $saleOrders): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    'DownloadSaleOrderRequest' => [
                        'SaleOrders' => [
                            'SaleOrder' => $saleOrders,
                        ],
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    private function buildOrderCancelXml(string $serviceName, array $orders): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    'DownloadBatchCancelOrderRequest' => [
                        'Orders' => [
                            'Order' => $orders,
                        ],
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    private function makeSaleOrder(array $overrides = []): array
    {
        $shipmentId = $overrides['ShipmentId'] ?? ('SHIP' . $this->faker->unique()->randomNumber(6, true));
        $base = [
            'TransactionId'          => SfTools::makeUniqueTransactionId(),
            'CompanyCode'            => $this->companyCode,
            'WarehouseCode'          => 'ZIPTO_IL1',
            'SfOrderType'            => '10',
            'ErpOrder'               => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'ShipmentId'             => $shipmentId,
            'ReceiverCompany'        => 'ACME Ltd',
            'ReceiverName'           => 'John Doe',
            'ReceiverZipCode'        => '10001',
            'ReceiverCountry'        => 'US',
            'ReceiverAddress'        => '123 Test Street',
            // service 验证必填
            'Carrier'                => 'TEMU',
            'CarrierProduct'         => 'US_USPS_GA',
            'WaybillNo'              => 'WB' . $this->faker->randomNumber(6, true),
            'WaybillNoPrintLabelUrl' => 'https://example.com/label.pdf',
            'OrderDetails'           => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => 'SKU' . $this->faker->randomNumber(5, true),
                        'ItemQuantity'    => 1,
                    ]
                ]
            ],
        ];
        return array_replace_recursive($base, $overrides);
    }

    private function makeCancelOrder(string $orderCode, array $overrides = []): array
    {
        $base = [
            'CompanyCode'   => $this->companyCode,
            'WarehouseCode' => 'IL1',
            'OrderCode'     => $orderCode,
            'ErpOrder'      => 'ERP' . $this->faker->unique()->randomNumber(6, true),
        ];
        return array_merge($base, $overrides);
    }

    private function insertExistingSfOrder(string $shipmentId): void
    {
        // 插入一条已存在的顺丰订单，触发服务层的幂等判断（ERROR_ORDER_ALREADY_EXISTS）
        // 只填必需字段以通过数据库非空限制
        SfCustomerLabelOrder::create([
            'outbound_order_id' => null,
            'sf_user_id'        => 1, // 任意正整数，占位
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_EXIST_' . $this->faker->randomNumber(4, true),
            'shipment_id'       => $shipmentId,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);
    }

    private function insertSoftDeletedSfOrder(string $shipmentId): void
    {
        $order = SfCustomerLabelOrder::create([
            'outbound_order_id' => null,
            'sf_user_id'        => 1,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_SOFT_' . $this->faker->randomNumber(4, true),
            'shipment_id'       => $shipmentId,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);
        $order->delete(); // 软删除
    }

    private function insertSfCommodityForSku(string $skuNo): void
    {
        $sfUser = SfUser::where('company_code', $this->companyCode)->firstOrFail();
        SfCommodity::create([
            'sf_user_id'     => $sfUser->id,
            'user_id'        => 80000,
            'commodity_id'   => 1,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'sku_no'         => $skuNo,
            'item_name'      => 'Test Item',
            'state'          => 'created',
        ]);
    }

    // ============== 创建接口（3.6）================

    /** @group SfExpress
     * 幂等成功
     */
    public function testOrderCreateWithLabelSuccessViaIdempotency(): void
    {
        $sale = $this->makeSaleOrder();
        // 预插入相同 ShipmentId 的记录，触发幂等成功
        $this->insertExistingSfOrder($sale['ShipmentId']);

        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
    }

    /** @group SfExpress
     * 一个成功幂等一个失败没有产品
     */
    public function testOrderCreateWithLabelPartialSuccess(): void
    {
        $ok = $this->makeSaleOrder();
        $bad = $this->makeSaleOrder([
            // 缺少必填 Carrier 以触发服务层校验失败
            'Carrier' => null,
        ]);
        // 让第一个通过幂等成功
        $this->insertExistingSfOrder($ok['ShipmentId']);

        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$ok, $bad]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * 创建成功
     */
    public function testOrderCreateWithLabelSuccess(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 生成 SF SKU 关联的 SKU
        factory(SfCommodity::class)->create([
            'sku_no'       => $commodity->SKU,
            'user_id'      => 80000,
            'sf_user_id'   => SfUser::where('company_code', $this->companyCode)->value('id'),
            'company_code' => $this->companyCode,
            'commodity_id' => $commodity->id,
        ]);
        $ok = $this->makeSaleOrder([
            'OrderDetails' => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => $commodity->SKU,
                        'ItemQuantity'    => 1,
                    ]
                ]
            ]
        ]);
        // 通过配置开关 mock SfTools::getSfLabelImageBase64，避免真实外部请求与 Mockery alias 冲突
        config(['sf_express.env' => 'testing']);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$ok]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        config(['sf_express.env' => env('APP_ENV')]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
    }

    /** @group SfExpress
     * 服务名错误
     */
    public function testOrderCreateWithLabelServiceMismatch(): void
    {
        $sale = $this->makeSaleOrder();
        $xml = $this->buildOrderCreateXml('UPLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $this->assertStringContainsString('<Head>ERR</Head>', $resp->getContent());
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_SERVICE_MISMATCH['code'] . '"', $resp->getContent());
    }

    private function buildOrderCreateXmlWithoutSaleOrders(string $serviceName): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    'DownloadSaleOrderRequest' => [
                        // 故意缺少 SaleOrders
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    /** @group SfExpress
     * 验证失败
     * */
    public function testOrderCreateWithLabelValidationError(): void
    {
        $xml = $this->buildOrderCreateXmlWithoutSaleOrders('DOWNLOAD_SALE_ORDER_SERVICE');
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>ERR</Head>', $content);
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_VALIDATION_FAILED['code'] . '">', $content);
    }

    /** @group SfExpress
     * 缺少必填参数
     */
    public function testOrderCreateWithLabelMissingLogisticsInterface(): void
    {
        $resp = $this->post(route('sf.order-create-with-label'), [
            // 缺少 logistics_interface
            'sys_code' => 'ZMT',
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>ERR</Head>', $content);
        $this->assertStringContainsString('<Error code="00001">', $content);
        $this->assertStringContainsString('logistics_interface missing', $content);
    }

    /** @group SfExpress
     * 响应 Content-Type 是 XML
     */
    public function testOrderCreateWithLabelResponseContentTypeIsXml(): void
    {
        $sale = $this->makeSaleOrder();
        $this->insertExistingSfOrder($sale['ShipmentId']);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $this->assertEquals('application/xml', $resp->headers->get('Content-Type'));
    }

    // ============== 取消接口（3.8）================

    /** @group SfExpress
     * 取消找不到订单
     */
    public function testOrderCancelNotFound(): void
    {
        $orderCode = 'CANCEL' . $this->faker->unique()->randomNumber(6, true);
        $xml = $this->buildOrderCancelXml('DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE', [
            $this->makeCancelOrder($orderCode),
        ]);
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString(SfExpressController::ERROR_ORDER_NOT_FOUND['message'], $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * 订单已取消，幂等成功
     */
    public function testOrderCancelAlreadyCancelledIsAccepted(): void
    {
        $orderCode = 'OC' . $this->faker->unique()->randomNumber(6, true);
        $this->insertSoftDeletedSfOrder($orderCode);

        $xml = $this->buildOrderCancelXml('DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE', [
            $this->makeCancelOrder($orderCode),
        ]);
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
    }

    /** @group SfExpress
     * 服务名称不匹配
     */
    public function testOrderCancelServiceMismatch(): void
    {
        $orderCode = 'CANCEL' . $this->faker->unique()->randomNumber(6, true);
        $xml = $this->buildOrderCancelXml('UPLOAD_BATCH_CANCEL_ORDER_SERVICE', [
            $this->makeCancelOrder($orderCode),
        ]);
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $this->assertStringContainsString('<Head>ERR</Head>', $resp->getContent());
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_SERVICE_MISMATCH['code'] . '"', $resp->getContent());
    }

    /** @group SfExpress
     *  缺失必填参数
     */
    public function testOrderCancelMissingLogisticsInterface(): void
    {
        $resp = $this->post(route('sf.order-cancel'), [
            // 不传 logistics_interface
            'sys_code' => 'ZMT',
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>ERR</Head>', $content);
        $this->assertStringContainsString('<Error code="00001">', $content);
        $this->assertStringContainsString('logistics_interface missing', $content);
    }


    /** @group SfExpress
     * 顺丰用户不存在（SF user not found）
     */
    public function testOrderCreateWithLabelSfUserNotFound(): void
    {
        $sale = $this->makeSaleOrder([
            'CompanyCode'   => 'NOT_EXIST',
            'WarehouseCode' => 'ZIPTO_IL1', // 映射为 IL1
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * 仓库代码不支持（ERROR_WAREHOUSE_CODE_NOT_SUPPORTED）
     */
    public function testOrderCreateWithLabelUnsupportedWarehouse(): void
    {
        $sale = $this->makeSaleOrder([
            'WarehouseCode'  => 'ZIPTO_NC1', // 映射为 NC1，配置中不支持
            'CarrierProduct' => 'US_USPS_GA',
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString(SfExpressController::ERROR_WAREHOUSE_CODE_NOT_SUPPORTED['message'], $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * 承运商/承运商产品不支持（ERROR_CARRIER_NOT_SUPPORTED）
     */
    public function testOrderCreateWithLabelUnsupportedCarrier(): void
    {
        $sale = $this->makeSaleOrder([
            'WarehouseCode'  => 'ZIPTO_IL1', // 合法映射
            'CarrierProduct' => 'NOT_SUPPORTED',
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString(SfExpressController::ERROR_CARRIER_NOT_SUPPORTED['message'], $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * Sku 不存在（ERROR_SF_SKU_NOT_FOUND）
     */
    public function testOrderCreateWithLabelMissingSku(): void
    {
        $sku = 'SKU_MISS_' . $this->faker->randomNumber(5, true);
        $sale = $this->makeSaleOrder([
            'WarehouseCode'  => 'ZIPTO_IL1',
            'CarrierProduct' => 'US_USPS_GA',
            'OrderDetails'   => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => $sku,
                        'ItemQuantity'    => 1,
                    ]
                ]
            ],
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString(SfExpressController::ERROR_SF_SKU_NOT_FOUND['message'], $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * ItemQuantity 为小数，触发 ERROR_ITEM_QUANTITY_INVALID
     */
    public function testOrderCreateWithLabelInvalidItemQuantityDecimal(): void
    {
        $sku = 'SKU_DEC_' . $this->faker->randomNumber(5, true);
        // 先插入一个商品，使得不会命中 Missing SKU 分支
        $this->insertSfCommodityForSku($sku);

        $sale = $this->makeSaleOrder([
            'WarehouseCode'  => 'ZIPTO_IL1',
            'CarrierProduct' => 'US_USPS_GA',
            'OrderDetails'   => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => $sku,
                        'ItemQuantity'    => 1.5, // 小数
                    ]
                ]
            ],
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString(SfExpressController::ERROR_ITEM_QUANTITY_INVALID['message'], $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * 订单不可取消（ERROR_ORDER_CANNOT_CANCEL）
     */
    public function testOrderCancelCannotCancel(): void
    {
        $orderCode = 'OCNC' . $this->faker->unique()->randomNumber(6, true);

        // 创建一个不可删除状态(sorted)的出库单，并关联到顺丰订单
        $outbound = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL,
            'state'      => 'sorted', // 不可删除
            'user_id'    => 80000,    // 确保数据访问范围内
        ]);
        // 强制将状态更新为明确不可删除的状态，避免模型事件干预
        $outbound->state = 'finished';
        $outbound->save();

        $sfOrder = SfCustomerLabelOrder::create([
            'outbound_order_id' => $outbound->id,
            'sf_user_id'        => SfUser::where('company_code', $this->companyCode)->value('id') ?? 1,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $orderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        // 断言不可删除（调试辅助）
        $this->assertFalse($sfOrder->outboundOrder->canDelete(), 'OutboundOrder can not be deleted');

        $xml = $this->buildOrderCancelXml('DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE', [
            $this->makeCancelOrder($orderCode),
        ]);
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString(SfExpressController::ERROR_ORDER_CANNOT_CANCEL['message'], $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /** @group SfExpress
     * 订单成功取消
     */
    public function testOrderCancelSuccess(): void
    {
        $orderCode = 'OCOK' . $this->faker->unique()->randomNumber(6, true);

        // 创建一个可删除状态(draft)的出库单，并关联到顺丰订单
        $outbound = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL,
            'state'      => 'draft', // 可删除
            'user_id'    => 80000,   // 确保数据访问范围内
        ]);

        SfCustomerLabelOrder::create([
            'outbound_order_id' => $outbound->id,
            'sf_user_id'        => SfUser::where('company_code', $this->companyCode)->value('id') ?? 1,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $orderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        $xml = $this->buildOrderCancelXml('DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE', [
            $this->makeCancelOrder($orderCode),
        ]);
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
    }
}
