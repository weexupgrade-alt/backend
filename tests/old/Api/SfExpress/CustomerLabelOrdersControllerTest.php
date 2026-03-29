<?php

namespace Tests\old\Api\SfExpress;

use App\Commodity;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfTransferOrder;
use App\Models\SfExpress\SfUser;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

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
            'user_id'      => 80000,
            'company_code' => $this->companyCode,
        ]);
        // 创建转运订单测试顺丰用户（供 A3069 CompanyCode 校验）
        factory(SfUser::class)->create([
            'user_id'      => 80000,
            'company_code' => 'A3069',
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
            'WarehouseCode'          => 'ORDY01DC',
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

    // ============== 转运订单辅助方法 ==================

    /**
     * 创建转运订单测试数据（满足 isTransferOrder 条件：CompanyCode=A3069 且 ItemQuantity>1）
     */
    private function makeTransferSaleOrder(array $overrides = []): array
    {
        $shipmentId = $overrides['ShipmentId'] ?? ('TRANSFER' . $this->faker->unique()->randomNumber(6, true));
        $base = [
            'TransactionId'          => SfTools::makeUniqueTransactionId(),
            'CompanyCode'            => 'A3069', // 转运订单的公司代码
            'WarehouseCode'          => 'ORDY01DC',
            'SfOrderType'            => '10',
            'ErpOrder'               => 'ERP_TRANSFER_' . $this->faker->unique()->randomNumber(6, true),
            'ShipmentId'             => $shipmentId,
            'ReceiverCompany'        => 'ACME Ltd',
            'ReceiverName'           => 'John Doe',
            'ReceiverZipCode'        => '10001',
            'ReceiverCountry'        => 'US',
            'ReceiverAddress'        => '123 Test Street',
            // 转运订单也需要 Carrier、CarrierProduct 和 WaybillNo（继承自父类验证规则）
            'Carrier'                => 'TRANSFER_CARRIER',
            'CarrierProduct'         => 'TRANSFER_PRODUCT',
            'WaybillNo'              => 'WB_TRANSFER_' . $this->faker->randomNumber(6, true),
            'WaybillNoPrintLabelUrl' => 'https://example.com/transfer_label.pdf',
            'OrderDetails'           => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => 'SKU_TRANSFER_' . $this->faker->randomNumber(5, true),
                        'ItemQuantity'    => 2, // 数量 > 1 满足转运订单条件
                    ]
                ]
            ],
        ];
        return array_replace_recursive($base, $overrides);
    }

    /**
     * 插入已存在的转运订单（用于幂等测试）
     */
    private function insertExistingSfTransferOrder(string $shipmentId): void
    {
        // 确保 A3069 用户存在
        $sfTransferUser = SfUser::firstOrCreate([
            'user_id'      => 80000,
            'company_code' => 'A3069',
        ]);

        SfTransferOrder::create([
            'outbound_order_id' => null,
            'sf_user_id'        => $sfTransferUser->id,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'A3069',
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_TRANSFER_EXIST_' . $this->faker->randomNumber(4, true),
            'shipment_id'       => $shipmentId,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);
    }

    /**
     * 插入已软删除的转运订单（用于取消幂等测试）
     */
    private function insertSoftDeletedSfTransferOrder(string $shipmentId): void
    {
        // 确保 A3069 用户存在
        $sfTransferUser = SfUser::firstOrCreate([
            'user_id'      => 80000,
            'company_code' => 'A3069',
        ]);

        $order = SfTransferOrder::create([
            'outbound_order_id' => null,
            'sf_user_id'        => $sfTransferUser->id,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'A3069',
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_TRANSFER_SOFT_' . $this->faker->randomNumber(4, true),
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
            'WarehouseCode' => 'ORDY01DC', // 映射为 IL1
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
    // public function testOrderCreateWithLabelUnsupportedCarrier(): void
    // {
    //     $sale = $this->makeSaleOrder([
    //         'WarehouseCode'  => 'ORDY01DC', // 合法映射
    //         'CarrierProduct' => 'NOT_SUPPORTED',
    //     ]);
    //     $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$sale]);
    //     $resp = $this->post(route('sf.order-create-with-label'), [
    //         'logistics_interface' => $xml,
    //         'sys_code'            => 'ZMT',
    //         'data_digest'         => SfTools::makeSign($xml),
    //     ]);
    //     $resp->assertStatus(200);
    //     $content = $resp->getContent();
    //     $this->assertStringContainsString('<Head>PART</Head>', $content);
    //     $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
    //     $this->assertStringContainsString(SfExpressController::ERROR_CARRIER_NOT_SUPPORTED['message'], $content);
    //     $this->assertStringContainsString('<Result>2</Result>', $content);
    // }

    /** @group SfExpress
     * Sku 不存在（ERROR_SF_SKU_NOT_FOUND）
     */
    public function testOrderCreateWithLabelMissingSku(): void
    {
        $sku = 'SKU_MISS_' . $this->faker->randomNumber(5, true);
        $sale = $this->makeSaleOrder([
            'WarehouseCode'  => 'ORDY01DC',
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
            'WarehouseCode'  => 'ORDY01DC',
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

    // ============== 转运订单创建测试（isTransferOrder 分支）================

    /** @group SfExpress
     * 转运订单幂等成功（已存在的转运订单）
     */
    public function testOrderCreateWithLabelTransferOrderIdempotency(): void
    {
        $transfer = $this->makeTransferSaleOrder();
        // 预插入相同 ShipmentId 的转运订单，触发幂等成功
        $this->insertExistingSfTransferOrder($transfer['ShipmentId']);

        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$transfer]);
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
     * 转运订单部分成功（一个幂等成功，一个失败）
     */
    public function testOrderCreateWithLabelTransferOrderPartialSuccess(): void
    {
        $ok = $this->makeTransferSaleOrder();
        $bad = $this->makeTransferSaleOrder([
            // 缺少必填 Carrier 以触发服务层校验失败
            'Carrier' => null,
        ]);
        // 让第一个通过幂等成功
        $this->insertExistingSfTransferOrder($ok['ShipmentId']);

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
     * 转运订单创建成功
     */
    public function testOrderCreateWithLabelTransferOrderSuccess(): void
    {
        // 使用 A3069 公司代码的顺丰用户（在 setUp 中已创建）
        $sfTransferUser = SfUser::firstOrCreate(
            ['user_id' => 80000, 'company_code' => 'A3069'],
            ['user_id' => 80000, 'company_code' => 'A3069']
        );

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 直接创建 SfCommodity，避免 factory 的副作用
        SfCommodity::create([
            'sf_user_id'     => $sfTransferUser->id,
            'user_id'        => 80000,
            'commodity_id'   => $commodity->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => 'A3069',
            'sku_no'         => (string)$commodity->SKU,
            'item_name'      => 'Test Transfer Item',
            'state'          => 'created',
        ]);
        // 直接构建完整的转运订单数据，确保 SKU 正确
        $shipmentId = 'TRANSFER' . $this->faker->unique()->randomNumber(6, true);
        $transfer = [
            'TransactionId'          => SfTools::makeUniqueTransactionId(),
            'CompanyCode'            => 'A3069',
            'WarehouseCode'          => 'ORDY01DC',
            'SfOrderType'            => '10',
            'ErpOrder'               => 'ERP_TRANSFER_' . $this->faker->unique()->randomNumber(6, true),
            'ShipmentId'             => $shipmentId,
            'ReceiverCompany'        => 'ACME Ltd',
            'ReceiverName'           => 'John Doe',
            'ReceiverZipCode'        => '10001',
            'ReceiverCountry'        => 'US',
            'ReceiverAddress'        => '123 Test Street',
            'Carrier'                => 'TRANSFER_CARRIER',
            'CarrierProduct'         => 'TRANSFER_PRODUCT',
            'WaybillNo'              => 'WB_TRANSFER_' . $this->faker->randomNumber(6, true),
            'WaybillNoPrintLabelUrl' => 'https://example.com/transfer_label.pdf',
            'OrderDetails'           => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => (string)$commodity->SKU,
                        'ItemQuantity'    => 2, // 数量大于1，触发转运订单
                    ]
                ]
            ],
        ];
        // 通过配置开关 mock SfTools::getSfLabelImageBase64，避免真实外部请求与 Mockery alias 冲突
        config(['sf_express.env' => 'testing']);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$transfer]);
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
     * 转运订单 SKU 不存在
     */
    public function testOrderCreateWithLabelTransferOrderMissingSku(): void
    {
        $sku = 'SKU_TRANSFER_MISS_' . $this->faker->randomNumber(5, true);
        $transfer = $this->makeTransferSaleOrder([
            'OrderDetails' => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => $sku,
                        'ItemQuantity'    => 2,
                    ]
                ]
            ],
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$transfer]);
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
     * 转运订单仓库不支持
     */
    public function testOrderCreateWithLabelTransferOrderUnsupportedWarehouse(): void
    {
        $transfer = $this->makeTransferSaleOrder([
            'WarehouseCode'  => 'ZIPTO_NC1', // 映射为 NC1，配置中不支持
            'CarrierProduct' => 'US_USPS_GA',
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$transfer]);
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
     * 转运订单顺丰用户不存在
     */
    public function testOrderCreateWithLabelTransferOrderSfUserNotFound(): void
    {
        $transfer = $this->makeTransferSaleOrder([
            'CompanyCode'   => 'A9999', // 不存在的转运公司代码
            'WarehouseCode' => 'ORDY01DC',
        ]);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$transfer]);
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
     * 转运订单 ItemQuantity 为小数，触发 ERROR_ITEM_QUANTITY_INVALID
     */
    public function testOrderCreateWithLabelTransferOrderInvalidItemQuantityDecimal(): void
    {
        $sku = 'SKU_TRANSFER_DEC_' . $this->faker->randomNumber(5, true);
        // 使用 A3069 公司代码的顺丰用户（在 setUp 中已创建）
        $sfTransferUser = SfUser::firstOrCreate(
            ['user_id' => 80000, 'company_code' => 'A3069'],
            ['user_id' => 80000, 'company_code' => 'A3069']
        );
        // 直接创建 SfCommodity，避免 factory 的副作用
        SfCommodity::create([
            'sf_user_id'     => $sfTransferUser->id,
            'user_id'        => 80000,
            'commodity_id'   => 1,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => 'A3069',
            'sku_no'         => $sku,
            'item_name'      => 'Test Transfer Item Decimal',
            'state'          => 'created',
        ]);

        // 直接构建完整的转运订单数据
        $shipmentId = 'TRANSFER_DEC_' . $this->faker->unique()->randomNumber(6, true);
        $transfer = [
            'TransactionId'          => SfTools::makeUniqueTransactionId(),
            'CompanyCode'            => 'A3069',
            'WarehouseCode'          => 'ORDY01DC',
            'SfOrderType'            => '10',
            'ErpOrder'               => 'ERP_TRANSFER_DEC_' . $this->faker->unique()->randomNumber(6, true),
            'ShipmentId'             => $shipmentId,
            'ReceiverCompany'        => 'ACME Ltd',
            'ReceiverName'           => 'John Doe',
            'ReceiverZipCode'        => '10001',
            'ReceiverCountry'        => 'US',
            'ReceiverAddress'        => '123 Test Street',
            'Carrier'                => 'TRANSFER_CARRIER',
            'CarrierProduct'         => 'TRANSFER_PRODUCT',
            'WaybillNo'              => 'WB_TRANSFER_DEC_' . $this->faker->randomNumber(6, true),
            'WaybillNoPrintLabelUrl' => 'https://example.com/transfer_label.pdf',
            'OrderDetails'           => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => $sku,
                        'ItemQuantity'    => 2.5, // 小数
                    ]
                ]
            ],
        ];
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$transfer]);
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

    // ============== 转运订单取消测试 ==================

    /** @group SfExpress
     * 转运订单成功取消
     */
    public function testOrderCancelTransferOrderSuccess(): void
    {
        $orderCode = 'TRANSFER_OK' . $this->faker->unique()->randomNumber(6, true);

        // 创建 A3069 公司代码的顺丰用户
        $sfTransferUser = factory(SfUser::class)->create([
            'user_id'      => 80000,
            'company_code' => 'A3069',
        ]);

        // 创建一个可删除状态(draft)的出库单，并关联到转运订单
        $outbound = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_TRANSFER,
            'state'      => 'draft', // 可删除
            'user_id'    => 80000,   // 确保数据访问范围内
        ]);

        SfTransferOrder::create([
            'outbound_order_id' => $outbound->id,
            'sf_user_id'        => $sfTransferUser->id,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'A3069',
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_TRANSFER_' . $this->faker->randomNumber(5, true),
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

    /** @group SfExpress
     * 转运订单不可取消（出库单状态不允许）
     */
    public function testOrderCancelTransferOrderCannotCancel(): void
    {
        $orderCode = 'TRANSFER_NC' . $this->faker->unique()->randomNumber(6, true);

        // 创建 A3069 公司代码的顺丰用户
        $sfTransferUser = factory(SfUser::class)->create([
            'user_id'      => 80000,
            'company_code' => 'A3069',
        ]);

        // 创建一个不可删除状态(finished)的出库单，并关联到转运订单
        $outbound = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_TRANSFER,
            'state'      => 'sorted', // 不可删除
            'user_id'    => 80000,    // 确保数据访问范围内
        ]);
        // 强制将状态更新为明确不可删除的状态，避免模型事件干预
        $outbound->state = 'finished';
        $outbound->save();

        $sfTransferOrder = SfTransferOrder::create([
            'outbound_order_id' => $outbound->id,
            'sf_user_id'        => $sfTransferUser->id,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'A3069',
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_TRANSFER_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $orderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        // 断言不可删除（调试辅助）
        $this->assertFalse($sfTransferOrder->outboundOrder->canDelete(), 'Transfer OutboundOrder can not be deleted');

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
     * 已取消的转运订单再次取消（幂等成功）
     */
    public function testOrderCancelTransferOrderAlreadyCancelled(): void
    {
        $orderCode = 'TRANSFER_CANCEL' . $this->faker->unique()->randomNumber(6, true);
        $this->insertSoftDeletedSfTransferOrder($orderCode);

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
     * 混合取消测试：一个三方上传订单成功取消，一个转运订单成功取消
     */
    public function testOrderCancelMixedOrdersSuccess(): void
    {
        $customerLabelOrderCode = 'MIX_CL_OK' . $this->faker->unique()->randomNumber(6, true);
        $transferOrderCode = 'MIX_TRANSFER_OK' . $this->faker->unique()->randomNumber(6, true);

        // 创建三方上传订单的可删除出库单
        $outbound1 = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL,
            'state'      => 'draft',
            'user_id'    => 80000,
        ]);
        SfCustomerLabelOrder::create([
            'outbound_order_id' => $outbound1->id,
            'sf_user_id'        => SfUser::where('company_code', $this->companyCode)->value('id') ?? 1,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_MIX_CL_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $customerLabelOrderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        // 创建转运订单的可删除出库单
        $sfTransferUser = factory(SfUser::class)->create([
            'user_id'      => 80000,
            'company_code' => 'A3069',
        ]);
        $outbound2 = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_TRANSFER,
            'state'      => 'draft',
            'user_id'    => 80000,
        ]);
        SfTransferOrder::create([
            'outbound_order_id' => $outbound2->id,
            'sf_user_id'        => $sfTransferUser->id,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => 'A3069',
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_MIX_TRANSFER_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $transferOrderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        $xml = $this->buildOrderCancelXml('DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE', [
            $this->makeCancelOrder($customerLabelOrderCode),
            $this->makeCancelOrder($transferOrderCode),
        ]);
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>2</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
    }

    /** @group SfExpress
     * 混合创建测试：一个三方上传订单成功，一个转运订单成功
     */
    public function testOrderCreateWithLabelMixedOrdersSuccess(): void
    {
        // 创建三方上传订单的商品
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 直接创建 SfCommodity，避免 factory 的副作用
        $sfCustomerLabelUser = SfUser::where('company_code', $this->companyCode)->first();
        SfCommodity::create([
            'sf_user_id'     => $sfCustomerLabelUser->id,
            'user_id'        => 80000,
            'commodity_id'   => $commodity1->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'sku_no'         => (string)$commodity1->SKU,
            'item_name'      => 'Test Customer Label Item',
            'state'          => 'created',
        ]);

        // 创建转运订单的商品和用户
        $sfTransferUser = SfUser::firstOrCreate(
            ['user_id' => 80000, 'company_code' => 'A3069'],
            ['user_id' => 80000, 'company_code' => 'A3069']
        );
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 直接创建 SfCommodity，避免 factory 的副作用
        SfCommodity::create([
            'sf_user_id'     => $sfTransferUser->id,
            'user_id'        => 80000,
            'commodity_id'   => $commodity2->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => 'A3069',
            'sku_no'         => (string)$commodity2->SKU,
            'item_name'      => 'Test Transfer Item',
            'state'          => 'created',
        ]);

        // 三方上传订单（ItemQuantity=1）
        $customerLabelOrder = $this->makeSaleOrder([
            'CompanyCode'    => $this->companyCode,
            'WarehouseCode'  => 'ORDY01DC',
            'Carrier'        => 'TEMU',
            'CarrierProduct' => 'US_USPS_GA',
            'OrderDetails'   => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => (string)$commodity1->SKU,
                        'ItemQuantity'    => 1, // 数量等于1，走三方上传订单流程
                    ]
                ]
            ]
        ]);

        // 转运订单（ItemQuantity>1）- 直接构建完整数据
        $transferShipmentId = 'TRANSFER_MIX_' . $this->faker->unique()->randomNumber(6, true);
        $transferOrder = [
            'TransactionId'          => SfTools::makeUniqueTransactionId(),
            'CompanyCode'            => 'A3069',
            'WarehouseCode'          => 'ORDY01DC',
            'SfOrderType'            => '10',
            'ErpOrder'               => 'ERP_TRANSFER_MIX_' . $this->faker->unique()->randomNumber(6, true),
            'ShipmentId'             => $transferShipmentId,
            'ReceiverCompany'        => 'ACME Ltd',
            'ReceiverName'           => 'John Doe',
            'ReceiverZipCode'        => '10001',
            'ReceiverCountry'        => 'US',
            'ReceiverAddress'        => '123 Test Street',
            'Carrier'                => 'TRANSFER_CARRIER',
            'CarrierProduct'         => 'TRANSFER_PRODUCT',
            'WaybillNo'              => 'WB_TRANSFER_MIX_' . $this->faker->randomNumber(6, true),
            'WaybillNoPrintLabelUrl' => 'https://example.com/transfer_label.pdf',
            'OrderDetails'           => [
                'OrderDetail' => [
                    [
                        'ErpOrderLineNum' => '1',
                        'SkuNo'           => (string)$commodity2->SKU,
                        'ItemQuantity'    => 2, // 数量大于1，走转运订单流程
                    ]
                ]
            ],
        ];

        // 通过配置开关 mock SfTools::getSfLabelImageBase64，避免真实外部请求
        config(['sf_express.env' => 'testing']);
        $xml = $this->buildOrderCreateXml('DOWNLOAD_SALE_ORDER_SERVICE', [$customerLabelOrder, $transferOrder]);
        $resp = $this->post(route('sf.order-create-with-label'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        config(['sf_express.env' => env('APP_ENV')]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>2</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
    }

    // ============== 补充测试：提升覆盖率到90%以上 ==============

    /** @group SfExpress
     * 取消订单时已有 delete_reason，跳过设置默认删除原因但仍成功取消
     */
    public function testOrderCancelWithExistingDeleteReason(): void
    {
        $orderCode = 'OC_EXIST_REASON_' . $this->faker->unique()->randomNumber(6, true);

        // 创建一个可删除状态的出库单
        $outbound = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL,
            'state'      => 'draft',
            'user_id'    => 80000,
        ]);

        // 创建订单并预设 delete_reason
        $sfOrder = SfCustomerLabelOrder::create([
            'outbound_order_id' => $outbound->id,
            'sf_user_id'        => SfUser::where('company_code', $this->companyCode)->value('id') ?? 1,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_EXIST_REASON_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $orderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
            'delete_reason'     => 'EXISTING_REASON', // 预设删除原因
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
        // 验证 delete_reason 没有被覆盖
        $this->assertDatabaseHas('sf_customer_label_orders', [
            'id'            => $sfOrder->id,
            'delete_reason' => 'EXISTING_REASON',
        ]);
    }

    /** @group SfExpress
     * 取消接口部分成功（一个成功一个失败）
     */
    public function testOrderCancelPartialSuccess(): void
    {
        $successOrderCode = 'OC_PART_OK_' . $this->faker->unique()->randomNumber(6, true);
        $failOrderCode = 'OC_PART_FAIL_' . $this->faker->unique()->randomNumber(6, true);

        // 创建一个可取消的订单
        $outbound1 = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL,
            'state'      => 'draft',
            'user_id'    => 80000,
        ]);
        SfCustomerLabelOrder::create([
            'outbound_order_id' => $outbound1->id,
            'sf_user_id'        => SfUser::where('company_code', $this->companyCode)->value('id') ?? 1,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_PART_OK_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $successOrderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        // 创建一个不可取消的订单（已完成的出库单）
        $outbound2 = factory(OutboundOrder::class)->create([
            'order_type' => ShippingOrder::TYPE_CUSTOMER_LABEL,
            'state'      => 'sorted',
            'user_id'    => 80000,
        ]);
        $outbound2->state = 'finished';
        $outbound2->save();
        SfCustomerLabelOrder::create([
            'outbound_order_id' => $outbound2->id,
            'sf_user_id'        => SfUser::where('company_code', $this->companyCode)->value('id') ?? 1,
            'user_id'           => 80000,
            'state'             => 'draft',
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'sf_order_type'     => '10',
            'erp_order'         => 'ERP_PART_FAIL_' . $this->faker->randomNumber(5, true),
            'shipment_id'       => $failOrderCode,
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ]);

        $xml = $this->buildOrderCancelXml('DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE', [
            $this->makeCancelOrder($successOrderCode),
            $this->makeCancelOrder($failOrderCode),
        ]);
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
    }

    /** @group SfExpress
     * 取消接口验证失败（缺少 Orders 字段）
     */
    public function testOrderCancelValidationError(): void
    {
        $xml = $this->buildOrderCancelXmlWithoutOrders('DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE');
        $resp = $this->post(route('sf.order-cancel'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $resp->assertStatus(200);
        $content = $resp->getContent();
        $this->assertStringContainsString('<Head>ERR</Head>', $content);
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_VALIDATION_FAILED['code'] . '">', $content);
    }

    /**
     * 构建没有 Orders 的取消请求 XML
     */
    private function buildOrderCancelXmlWithoutOrders(string $serviceName): string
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
                        // 故意缺少 Orders
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    /** @group SfExpress
     * 取消接口响应 Content-Type 是 XML
     */
    public function testOrderCancelResponseContentTypeIsXml(): void
    {
        $orderCode = 'OC_CT_' . $this->faker->unique()->randomNumber(6, true);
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
        $this->assertEquals('application/xml', $resp->headers->get('Content-Type'));
    }
}
