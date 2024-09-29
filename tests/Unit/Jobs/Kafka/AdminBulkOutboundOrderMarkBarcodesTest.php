<?php

namespace Tests\Unit\Jobs\Kafka;

use Tests\FeatureTestCase;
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

class AdminBulkOutboundOrderMarkBarcodesTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->mockMessageServer();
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
        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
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
        $outboundOrder->runEvent('to_lock_and_sort');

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
            'orderId' => $outboundOrder->orderId,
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
        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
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
        $outboundOrder->runEvent('to_lock_and_sort');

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
            'orderId' => $outboundOrder->orderId,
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

        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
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
            'orderId' => $outboundOrder->orderId,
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
        $outboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'confirming'
        ]);

        $outboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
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
        $code = $job->handle();
        $this->assertEquals(-5, $code);
    }

    /** 测试打水印异步任务失败 */
    public function testAsyncDealFailedJobs()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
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
            'orderId' => $bulkOutboundOrder->orderId,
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

    /**
     * 测试打水印异步任务成功
     * @deprecated 异步任务和打水印解耦了，无需再验证
     */
//    public function testAsyncDealSuccessJobs()
//    {
//        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(
//            [
//                'type' => \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL
//            ]
//        );
//        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
//        $bulkOutboundOrder->save();
//        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
//            'order_id' => $bulkOutboundOrder->id,
//        ]);
//        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
//            'delivery_id' => $delivery->id,
//        ]);
//        $originParams = [];
//        $targets = [$bulkOutboundOrder->id];
//        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, factory(User::class)->make(), $originParams);
//        $backendTaskDetails = $service->getDetails();
//
//        $data = [
//            'ids' => $box->id,
//            'result' => [
//                'files' => [
//                    [
//                        'oss' => 'http://www.baidu.com',
//                    ]
//                ],
//            ],
//            'dataId' => $bulkOutboundOrder->id,
//            'orderId' => $bulkOutboundOrder->orderId,
//            'backendTaskId' => $backendTaskDetails['id'],
//            'boxCount' => 1,
//        ];
//        $job = new AdminBulkOutboundOrderMarkBarcodes(json_decode(json_encode($data)));
//        $code = $job->handle();
//        $this->assertEquals(0, $code);
//        $service = BackendTaskService::makeFromExisted($backendTaskDetails['id']);
//        $backendTaskDetails = $service->getDetails();
//        // 异步任务成功数量为1
//        $this->assertEquals(1, $backendTaskDetails['succeed_num']);
//    }
}
