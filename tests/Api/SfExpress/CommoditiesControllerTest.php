<?php
// phpcs:ignoreFile

namespace Tests\Api\SfExpress;

use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class CommoditiesControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $companyCode;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 设置测试用户ID
        config(['sf_express.test.user_id' => 80000]);
        $this->companyCode = 'ZMT';
        // 创建测试用户
        factory(SfUser::class)->create([
            'user_id'        => 80000,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
    }

    private function buildCommodityCreateXml(string $serviceName, array $items): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    '_attr'                  => ['xsi:type' => 'canghaiSkuSendRequestBodyDTO'],
                    'DownloadOmsItemRequest' => [
                        'SysCode' => SfTools::getSfSysCode(),
                        'Items'   => [
                            'Item' => $items,
                        ],
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    private function makeItem(array $overrides = []): array
    {
        $base = [
            'TransactionId'           => SfTools::makeUniqueTransactionId(),
            'CompanyCode'             => $this->companyCode,
            'SkuNo'                   => 'SKU' . $this->faker->randomNumber(6, true),
            'ItemName'                => 'Item ' . $this->faker->word,
            'IsPresent'               => 'N',
            'IsVirtualProduct'        => 'N',
            'IsFragile'               => 'N',
            'SerialNumTrackInbound'   => 'N',
            'SerialNumTrackOutbound'  => 'N',
            'SerialNumTrackInventory' => 'N',
            'BomAction'               => 'N',
        ];
        return array_merge($base, $overrides);
    }

    /**
     * @group SfExpress
     * 测试商品下发成功
     */
    public function testCommodityCreateSuccess(): void
    {
        $xml = $this->buildCommodityCreateXml('DOWNLOAD_ITEM_SERVICE', [
            $this->makeItem(),
        ]);

        $response = $this->post(route('sf.commodity-create'), ['logistics_interface' => $xml, 'sys_code' => 'ZMT', 'data_digest' => SfTools::makeSign($xml)]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Head>OK</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
        $this->assertStringContainsString('SKU success: 1 fail: 0', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
    }

    /**
     * @group SfExpress
     * 测试商品下发部分成功（PART）
     */
    public function testCommodityCreatePartialSuccess(): void
    {
        $valid = $this->makeItem();
        // 缺失必填字段（服务层）使其校验失败，从而形成部分成功
        $invalid = $this->makeItem(['IsPresent' => null]);

        $xml = $this->buildCommodityCreateXml('DOWNLOAD_ITEM_SERVICE', [$valid, $invalid]);

        $response = $this->post(route('sf.commodity-create'), ['logistics_interface' => $xml, 'sys_code' => 'ZMT', 'data_digest' => SfTools::makeSign($xml)]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
    }

    /**
     * @group SfExpress
     * 测试服务名称不匹配
     */
    public function testCommodityCreateServiceNameMismatch(): void
    {
        $code = SfExpressController::ERROR_SERVICE_MISMATCH['code'];
        // 传入错误的service名称
        $xml = $this->buildCommodityCreateXml('UPLOAD_ITEM_SERVICE', [
            $this->makeItem(),
        ]);

        $response = $this->post(route('sf.commodity-create'), ['logistics_interface' => $xml, 'sys_code' => 'ZMT', 'data_digest' => SfTools::makeSign($xml)]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Head>ERR</Head>', $content);
        $this->assertStringContainsString('<Error code="' . $code . '">', $content);
    }

    /**
     * 构建缺少 Items 节点的请求 XML，用于触发请求级别的验证错误。
     */
    private function buildCommodityCreateXmlWithoutItems(string $serviceName): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    '_attr'                  => ['xsi:type' => 'canghaiSkuSendRequestBodyDTO'],
                    'DownloadOmsItemRequest' => [
                        'SysCode' => SfTools::getSfSysCode(),
                        // 故意省略 Items
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }

    /**
     * @group SfExpress
     * 缺少 Items 触发控制器请求校验失败（ERR，代码 00400）
     */
    public function testCommodityCreateValidationErrorMissingItems(): void
    {
        $xml = $this->buildCommodityCreateXmlWithoutItems('DOWNLOAD_ITEM_SERVICE');

        $response = $this->post(route('sf.commodity-create'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Head>ERR</Head>', $content);
        $this->assertStringContainsString('<Error code="' . SfExpressController::ERROR_VALIDATION_FAILED['code'] . '">', $content);
        // 错误信息通常包含缺失字段关键字
        $this->assertTrue(
            str_contains($content, 'DownloadOmsItemRequest') || str_contains($content, 'Items') || str_contains($content, 'required')
        );
    }

    /**
     * @group SfExpress
     * 全部明细被拒绝（0 接受，2 拒绝），Head 应为 PART
     */
    public function testCommodityCreateAllRejected(): void
    {
        $invalid1 = $this->makeItem(['IsPresent' => null]);
        $invalid2 = $this->makeItem(['IsPresent' => null]);
        $xml = $this->buildCommodityCreateXml('DOWNLOAD_ITEM_SERVICE', [$invalid1, $invalid2]);

        $response = $this->post(route('sf.commodity-create'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>0</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>2</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringNotContainsString('<Result>1</Result>', $content);
    }

    /**
     * @group SfExpress
     * 明细公司编码找不到对应 SF 用户，逐条返回 Result=2 且包含提示
     */
    public function testCommodityCreateSfUserNotFound(): void
    {
        $item = $this->makeItem([
            'CompanyCode' => 'NOT_EXIST',
        ]);
        $xml = $this->buildCommodityCreateXml('DOWNLOAD_ITEM_SERVICE', [$item]);

        $response = $this->post(route('sf.commodity-create'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Head>PART</Head>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>0</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('Cannot find the corresponding SF user information', $content);
    }

    /**
     * @group SfExpress
     * 缺少 logistics_interface 参数由中间件直接拦截（00001）
     */
    public function testCommodityCreateMissingLogisticsInterface(): void
    {
        $response = $this->post(route('sf.commodity-create'), [
            // 不传 logistics_interface
            'sys_code' => 'ZMT',
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Head>ERR</Head>', $content);
        $this->assertStringContainsString('<Error code="00001">', $content);
        $this->assertStringContainsString('logistics_interface missing', $content);
    }

    /**
     * @group SfExpress
     * 响应头应为 application/xml
     */
    public function testCommodityCreateResponseContentTypeIsXml(): void
    {
        $xml = $this->buildCommodityCreateXml('DOWNLOAD_ITEM_SERVICE', [$this->makeItem()]);
        $response = $this->post(route('sf.commodity-create'), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $this->assertEquals('application/xml', $response->headers->get('Content-Type'));
    }
}
