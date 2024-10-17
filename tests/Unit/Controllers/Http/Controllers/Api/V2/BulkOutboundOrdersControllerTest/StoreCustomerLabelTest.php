<?php

namespace Tests\Unit\Controllers\Http\Controllers\Api\V2\BulkOutboundOrdersControllerTest;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\Unit\Controllers\Http\Controllers\Traits\ImagesToPdfTest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use phpmock\phpunit\PHPMock;
use Tests\TestCase;
use Tests\Traits\SignIn;

class StoreCustomerLabelTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;
    use WithFaker;
    use PHPMock;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
            ]);
        });
        config(['services.zfiles.server_uri_js' => 'http://google.com:81']);
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group test-storage-customer-label-reference
     * @return void
     */
    public function testStoreCustomerLabelReference()
    {
        Queue::fake();

        $url = route('api.v2.bulk-OutboundOrders.storeCustomerLabel');
        $user = User::query()->find(80000);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);

        $pdfContent = ImagesToPdfTest::$pdfContent;
        $curl = $this->getFunctionMock('\App', 'curl_exec');
        $curl->expects($this->any())->willReturn(base64_decode($pdfContent));

        $requestData = [
            'warehouse_id' => 1,
            'erp_name' => 'sishun',
            'erp_order_id' => mt_rand(100000, 999999),
            'type' => 'customer_label',
            'formData' => [
                'reference_1' => 'reference_1',
                'reference_2' => 'reference_2',
            ],
            'boxes' => [
                [
                    'tracking_no' => '1231231',
                    'label_image_url' => "www.baidu.com",
                    'items' => [
                        [
                            'id' => $bulkCommodity->id,
                            'count' => 1,
                        ]
                    ]
                ]
            ],
        ];
        $response = $this->apiSignIn($user)->postJson($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 查看参考号是否写入成功
        $orderId = $content['orderId'];
        $order = BulkOutboundOrder::query()->where('orderId', $orderId)->first();
        $this->assertEquals('customer_label', $order->order_type);
        $deliveries = $order->deliveries[0];
        $this->assertEquals('reference_1', $deliveries->reference_1);
        $this->assertNotEquals('reference_2', $deliveries->reference_2);
    }
}
