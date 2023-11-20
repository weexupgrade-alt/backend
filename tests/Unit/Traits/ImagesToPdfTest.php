<?php

namespace Tests\Unit\Traits;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\ZFilesService;
use App\Traits\ImagesToPdf;
use App\User;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Client;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ImagesToPdfTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;
    use ImagesToPdf;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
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
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => 'CHARGE_NAME_PACKING',
                    'name' => 'CHARGE_NAME_PACKING',
                ],
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                    'name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                    'name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                    'name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                    'name' => 'CHARGE_NAME_BUSY_SEASON',
                ],
            ]);
        });

        $this->mock(ImagesToPdf::class, function ($mock) {
            $mock->shouldReceive('uploadBase64Image')->withAnyArgs();
            $mock->shouldReceive('uploadOss')->withAnyArgs();
        });

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        config(['services.zfiles.server_uri_js' => 'http://google.com:81']);
    }

    public function createOrder($jsonData)
    {
        $erpName = $jsonData['erp_name'];
        $erpOrderId = $jsonData['erp_order_id'];
        $warehouseId = $jsonData['warehouse_id'];
        $type = $jsonData['type'];
        $boxes = $jsonData['boxes'];

        try {
            $order = new BulkOutboundOrder();
            $order->erp_name = $erpName;
            $order->erp_order_id = $erpOrderId;

            if (isset($orderMeta['poNumber'])) {
                $order->sales_order_meta = json_encode(['poNumber' => $orderMeta['poNumber']]);
            }

            $order->warehouse_id = $warehouseId;
            $order->user_id = 80000;
            $order->type = $type;
            $order->save();

            $order->createCustomerLabelOrderFromData($boxes);
//            $order->confirm();

            return ["orderId" => $order->orderId];
        } catch (\Exception $ex) {
            print_r($ex->getTraceAsString());
            throw new LogicException('创建失败: ' . $ex->getMessage());
        }
    }

    /**
     * 验证v2 创建大宗第三方上传订单，  通过url的形式传递 label
     * @test
     * @group zpc-images-to-pdf-test
     * @return void
     */
    public function testUrlToPdf()
    {
        $user = User::query()->find(80000);
        $user->api_token = str_random(10);
        $user->save();

        $jsonData = [
            'warehouse_id' => 1,
            'erp_name' => 'sishun',
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'erp_order_id' => str_random(6),
            'boxes' => [
                [
                    'items' => [
                        [
                            'id' => factory(BulkCommodity::class)->create([
                                'user_id' => 80000,
                            ])->id,
                            'count' => 10,
                        ],
                    ],
                    'tracking_no' => str_random(6),
                    'label_image_url' => "https://www.dianxiaomi.com/printOverseaMbApi.htm?uid=2727492&oId=170436969999141930&aId=170436946704277622&aType=248690&sign=5d2b9342f8711e8408b7abff5de47751&type=1"
                ]
            ],
        ];
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ]);
        auth()->login($user);
        // 第一次上传，提交一个 pdf 类型的url，查看是否创建成功
//        $response = $this->withHeaders([
//            'Authorization' => 'Bearer ' . $user->api_token
//        ])->postJson(
//            "api/v2/bulk-outbound-orders/customer-label",
//        );
        $content = $this->createOrder($jsonData);
        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();
        $this->assertTrue(!empty($order->deliveries[0]->boxes[0]->label_image_url));

        // 在提交一个 图片类型的，查看是否能够正常转为pdf
        // https://zipto-stage.oss-cn-hongkong.aliyuncs.com//commodities/2023/11/5f2baa62-0a03-41ed-a7fe-893d536e5ae1?x-oss-process=image/resize,w_100

        $jsonData = [
            'warehouse_id' => 1,
            'erp_name' => 'sishun',
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'erp_order_id' => str_random(6),
            'boxes' => [
                [
                    'items' => [
                        [
                            'id' => factory(BulkCommodity::class)->create([
                                'user_id' => 80000,
                            ])->id,
                            'count' => 10,
                        ],
                    ],
                    'tracking_no' => str_random(6),
                    'label_image_url' => "https://zipto-stage.oss-cn-hongkong.aliyuncs.com//commodities/2023/11/5f2baa62-0a03-41ed-a7fe-893d536e5ae1?x-oss-process=image/resize,w_100"
                ]
            ],
        ];
        $content = $this->createOrder($jsonData);
        $order = BulkOutboundOrder::query()->orderBy('id', 'desc')->first();
        $this->assertTrue(!empty($order->deliveries[0]->boxes[0]->label_image_url));
    }
}
