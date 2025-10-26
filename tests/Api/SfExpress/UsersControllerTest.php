<?php

namespace Tests\Api\SfExpress;

use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class UsersControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $api;// 下发

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 设置货主下发接口路由
        $this->api = 'sf.users-store';
        config(['sf_express.test.user_id' => 80000]);
    }

    /**
     * @group SfExpress
     * 供应商下发接口 - 字段验证失败
     */
    public function testUsersStoreFieldValidateFail()
    {
        $vendor[] = [
            'TransactionId' => '', // 为空，触发验证失败
            'CompanyCode'   => 'SCCTEST3',
            'VendorCode'    => 'SCCTEST3',
            'VendorName'    => 'SCCTEST3',
            'IsActive'      => 'Y',
        ];
        $xml = $this->buildData('DOWNLOAD_VENDOR_SERVICE', $vendor);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Message>Vendor success: 0 fail: 1</Message>', $content);
        $this->assertStringContainsString('<Note>The given data was invalid.</Note>', $content);
        $this->assertStringContainsString('<TransactionId></TransactionId>', $content);
    }

    /**
     * @group SfExpress
     * 供应商下发接口 - 服务名称不匹配
     */
    public function testUsersStoreServiceNameNotMatch()
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => 'error', 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    'error' => [
                        'Vendors' => [
                            'Vendor' => [],
                        ],
                    ],
                ],
            ],
        ];
        $xml = SfTools::arrayToXml($request);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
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
     * transaction_id 重复请求
     */
    public function testUsersStoreTransactionIdRepeat()
    {
        $vendor[] = [
            'TransactionId' => 'SCCTEST3',
            'CompanyCode'   => 'SCCTEST3',
            'VendorCode'    => 'SCCTEST3',
            'VendorName'    => 'SCCTEST3',
            'IsActive'      => 'Y',
        ];
        $xml = $this->buildData('DOWNLOAD_VENDOR_SERVICE', $vendor);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Message>Vendor success: 1 fail: 0</Message>', $content);

        // 重复请求
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Message>Vendor success: 0 fail: 1</Message>', $content);
        $this->assertStringContainsString('<TransactionId>SCCTEST3</TransactionId>', $content);
        $this->assertStringContainsString('<Note>Duplicate TransactionId: SCCTEST3</Note>', $content);
    }

    /**
     * @group SfExpress
     * 插入 2 条记录 2条成功
     */
    public function testUsersStoreInsertTwoRecord()
    {
        $vendor[] = [
            'TransactionId' => 'SCCTEST3',
            'CompanyCode'   => 'SCCTEST3',
            'VendorCode'    => 'SCCTEST3',
            'VendorName'    => 'SCCTEST3',
            'IsActive'      => 'Y',
        ];
        $vendor[] = [
            'TransactionId' => 'SCCTEST4',
            'CompanyCode'   => 'SCCTEST4',
            'VendorCode'    => 'SCCTEST4',
            'VendorName'    => 'SCCTEST4',
            'Active'      => 'Y',
        ];
        $xml = $this->buildData('DOWNLOAD_VENDOR_SERVICE', $vendor);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response', $content);
        $this->assertStringContainsString('<RejectedTransactions>0</RejectedTransactions>', $content);
        $this->assertStringContainsString('<Message>Vendor success: 2 fail: 0</Message>', $content);
        $this->assertStringContainsString('<TransactionId>SCCTEST3</TransactionId>', $content);
        $this->assertStringContainsString('<TransactionId>SCCTEST4</TransactionId>', $content);
        $this->assertStringContainsString('<Note>success</Note>', $content);
        // 检查数据库是否有数据
        $data = SfUser::query()->whereIn('transaction_id', ['SCCTEST3', 'SCCTEST4'])->get()->toArray();
        $this->assertCount(2, $data);
        $this->assertEquals('SCCTEST3', $data[0]['transaction_id']);
        $this->assertEquals('SCCTEST3', $data[0]['company_code']);
        $this->assertEquals('SCCTEST3', $data[0]['vendor_code']);
        $this->assertEquals('SCCTEST3', $data[0]['vendor_name']);
        $this->assertEquals('SCCTEST4', $data[1]['transaction_id']);
        $this->assertEquals('SCCTEST4', $data[1]['company_code']);
        $this->assertEquals('SCCTEST4', $data[1]['vendor_code']);
    }

    /**
     * @group SfExpress
     * 插入 2 条记录 1条成功 1条失败（缺少参数）
     */
    public function testUsersStoreInsertTwoRecordOneFail()
    {
        $vendor[] = [
            'TransactionId' => 'SCCTEST3',
            'CompanyCode'   => 'SCCTEST3',
            'VendorCode'    => 'SCCTEST3',
            'VendorName'    => 'SCCTEST3',
            'IsActive'      => 'Y',
        ];
        $vendor[] = [
            'TransactionId' => '',
            'CompanyCode'   => 'SCCTEST4',
            'VendorCode'    => 'SCCTEST4',
            'VendorName'    => 'SCCTEST4',
        ];
        $xml = $this->buildData('DOWNLOAD_VENDOR_SERVICE', $vendor);
        $response = $this->post(route($this->api), [
            'logistics_interface' => $xml,
            'sys_code'            => 'ZMT',
            'data_digest'         => SfTools::makeSign($xml),
        ]);
        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringContainsString('<Response', $content);
        $this->assertStringContainsString('<RejectedTransactions>1</RejectedTransactions>', $content);
        $this->assertStringContainsString('<AcceptedTransactions>1</AcceptedTransactions>', $content);
        $this->assertStringContainsString('<Message>Vendor success: 1 fail: 1</Message>', $content);
        $this->assertStringContainsString('<TransactionId>SCCTEST3</TransactionId>', $content);
        $this->assertStringContainsString('<Result>1</Result>', $content);
        $this->assertStringContainsString('<Note>success</Note>', $content);
        $this->assertStringContainsString('<TransactionId></TransactionId>', $content);
        $this->assertStringContainsString('<Result>2</Result>', $content);
        $this->assertStringContainsString('<Note>The given data was invalid.</Note>', $content);
    }

    /**
     * 设置货主下发结构
     *
     * @param string $serviceName
     * @param array  $vendor
     *
     * @return string
     */
    private function buildData(string $serviceName, array $vendor): string
    {
        $request = [
            'Request' => [
                '_attr' => ['service' => $serviceName, 'lang' => 'en_US'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => [
                    'DownloadVendorRequest' => [
                        'Vendors' => [
                            'Vendor' => $vendor,
                        ],
                    ],
                ],
            ],
        ];
        return SfTools::arrayToXml($request);
    }
}
