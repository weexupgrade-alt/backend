<?php

namespace Tests\Unit\Jobs\Kafka;

use Tests\TestCase;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Database\Seeders\TestingSeeder;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Services\BackendTask\BackendTaskService;
use App\Services\BackendTask\BTaskBulkOutboundOrdersConfirm;
use App\User;

class AdminBulkOutboundOrderMarkBarcodesTest extends TestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }
    /**
     * 测试队列
     */
    public function testQueue()
    {
        \Queue::fake();

        $taskHash = md5('AdminBulkOutboundOrderMarkBarcodes');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        AdminBulkOutboundOrderMarkBarcodes::dispatch($data);

        \Queue::assertPushedOn('file-service', AdminBulkOutboundOrderMarkBarcodes::class);
        \Queue::assertPushed(AdminBulkOutboundOrderMarkBarcodes::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    /**
     * 测试正常
     */
    public function testHandle()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
            ]);
        });


        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
        ]);

        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $outboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'http://www.baidu.com',
            'delivery_id' => $delivery->id,
        ]);

        $outboundOrder->refresh();
        $outboundOrder->runEvent('mark_label');

        $data = [
            'ids' => $box->id,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'dataId' => $outboundOrder->id,
            'orderId' =>  $outboundOrder->orderId,
            'boxCount' => 1,
        ];

        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code = $job->handle();
        // 打水印成功状态码
        $this->assertEquals(0, $code);
        // 订单回滚为草稿
        $this->assertEquals(\App\BulkOutboundOrder::STATE_WAITING_FOR_SORT, $outboundOrder->refresh()->currentState());

        $this->assertStringContains($data['result']['files'][0]['oss'], $box->refresh()->getAttribute('label_image_url'));
    }

    /**
     * 测试正常
     */
    public function testFileServiceError()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
        ]);

        $orderAddress = factory(\App\OrderAddress::class)->create([
            'id' => 1,
            'orderable_id' => $outboundOrder->id,
        ]);

        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $outboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'http://www.baidu.com',
            'delivery_id' => $delivery->id,
        ]);
        $outboundOrder->refresh();
        $outboundOrder->runEvent('mark_label');

        $data = [
            'error' => '出错',
            'ids' => $box->id,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'dataId' => $outboundOrder->id,
            'orderId' =>  $outboundOrder->orderId,
            'boxCount' => 1,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code = $job->handle();
        // 打水印出错状态码
        $this->assertEquals(-1, $code);
        // 订单回滚为草稿
        $this->assertEquals(\App\BulkOutboundOrder::STATE_DRAFT, $outboundOrder->refresh()->currentState());
    }

    /**
     * 测试状态错误
     */
    public function testStateError()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
        ]);

        $data = [
            'error' => '出错',
            'ids' => 1,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'dataId' => $outboundOrder->id,
            'orderId' =>  $outboundOrder->orderId,
            'boxCount' => 1,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code = $job->handle();
        // 打水印出错状态码
        $this->assertEquals(-4, $code);
        // 订单回滚为草稿
    }


    /**
     * 测试箱子不存在
     */
    public function testBoxNotExists()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'confirming'
        ]);

        $outboundOrder->state = 'confirming';
        $outboundOrder->save();

        $data = [
            'ids' => 2, //不存在的箱子id
            'dataId' => '1',
            'orderId' => '1',
            'boxCount' => 1,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $return = $job->handle();
        $this->assertEquals(-2, $return);
    }

    /**
     * 测试订单不存在
     */
    public function testOrderNotExists()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });


        $data = [
            'ids' => 2,
            'dataId' => '2', //不存在的订单id
            'orderId' => '2',
            'boxCount' => 1,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $return = $job->handle();
        $this->assertEquals(-3, $return);
    }

    private function assertStringContains($needle, $haystack)
    {
        $this->assertMatchesRegularExpression('/' . preg_quote($needle, '/') . '/', $haystack);
    }

    /**
     * 测试抛出异常
     */
    public function testException()
    {
        $data = [
            'dataId' => 'exception',
            'orderId' => '',
            'boxCount' => 0,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals($code, -6);
    }

    /**
     * 测试正常
     */
    public function testNotGetLock()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $data = [
            'ids' => 1,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'dataId' => '1',
            'orderId' => '1',
            'boxCount' => 1,
        ];

        \App\BulkOutboundOrderDeliveryBox::unsetEventDispatcher();

        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'orderId' => 1,
            'warehouse_id' => 1,
            'state' => 'confirming'
        ]);

        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $outboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'http://www.baidu.com',
            'delivery_id' => $delivery->id,
        ]);

        Cache::lock('AdminBulkOutboundOrderMarkBarcodesLock' . $outboundOrder->orderId, 20)->get();

        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code =  $job->handle();
        $this->assertEquals(-5, $code);
    }

    /** 测试打水印异步任务失败 */
    public function testAsyncDealFailedJobs()
    {

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_CONFIRMING;
        $bulkOutboundOrder->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, factory(User::class)->make(), $originParams);
        $backendTaskDetails = $service->getDetails();

        $data = [
            'error' => '出错',
            'ids' => $box->id,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'dataId' => $bulkOutboundOrder->id,
            'orderId' =>  $bulkOutboundOrder->orderId,
            'backendTaskId' => $backendTaskDetails['id'],
            'boxCount' => 1,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $job->handle();
        $service = BackendTaskService::makeFromExisted($backendTaskDetails['id']);
        $backendTaskDetails = $service->getDetails();
        // 异步任务结果为打水印失败
        $this->assertEquals('订单 Label 打水印失败', $backendTaskDetails['failedDetails'][0]['error']);
        $this->assertEquals(1, $backendTaskDetails['failed_num']);
    }

    /** 测试打水印异步任务成功 */
    public function testAsyncDealSuccessJobs()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
            ]);
        });

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(
            [
                'type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
            ]
        );
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_CONFIRMING;
        $bulkOutboundOrder->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, factory(User::class)->make(), $originParams);
        $backendTaskDetails = $service->getDetails();

        $data = [
            'ids' => $box->id,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'dataId' => $bulkOutboundOrder->id,
            'orderId' =>  $bulkOutboundOrder->orderId,
            'backendTaskId' => $backendTaskDetails['id'],
            'boxCount' => 1,
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals(0, $code);
        $service = BackendTaskService::makeFromExisted($backendTaskDetails['id']);
        $backendTaskDetails = $service->getDetails();
        // 异步任务成功数量为1
        $this->assertEquals(1, $backendTaskDetails['succeed_num']);
    }
}
