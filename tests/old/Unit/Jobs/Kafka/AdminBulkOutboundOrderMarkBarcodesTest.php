<?php

namespace Tests\old\Unit\Jobs\Kafka;

use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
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

        $taskHash = md5('OutboundOrderLabelWatermark');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        OutboundOrderLabelWatermark::dispatch($data);

        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);
        \Queue::assertPushed(OutboundOrderLabelWatermark::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    /**
     * 测试正常
     */
    public function testHandle()
    {
        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => \App\OutboundOrder::TYPE_CUSTOMER_LABEL,
            'label_image_url' => 'http://www.baidu.com',
        ]);


        $outboundOrder->refresh();
        $outboundOrder->runEvent('confirming');

        $data = [
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'ids' => $outboundOrder->id,
            'orderId' => $outboundOrder->orderId,
            'boxCount' => 1,
            'labelMd5Suffix' => '',
            'sort_area' => OutboundOrder::SORT_AREA_RACK,
        ];

        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        // 打水印成功状态码
        $this->assertEquals(0, $code);
        // 订单回滚为草稿
        $this->assertEquals(\App\OutboundOrder::STATE_WAITING_FOR_SORT, $outboundOrder->refresh()->currentState());

        $this->assertStringContains($data['result']['files'][0]['oss'], $outboundOrder->refresh()->getAttribute('label_image_url'));
    }

    /**
     * 测试正常
     */
    public function testFileServiceError()
    {
        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => \App\OutboundOrder::TYPE_CUSTOMER_LABEL,
            'label_image_url' => 'http://www.baidu.com',
        ]);

        $orderAddress = factory(\App\OrderAddress::class)->create([
            'id' => 1,
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $outboundOrder->refresh();
        $outboundOrder->runEvent('confirming');

        $data = [
            'error' => '出错', // @codingStandardsIgnoreLine
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'ids' => $outboundOrder->id,
            'orderId' => $outboundOrder->orderId,
            'boxCount' => 1,
            'labelMd5Suffix' => '',
            'sort_area' => OutboundOrder::SORT_AREA_RACK,
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        // 打水印出错状态码
        $this->assertEquals(-6, $code);
        // 订单回滚为草稿
        $this->assertEquals(\App\OutboundOrder::STATE_DRAFT, $outboundOrder->refresh()->currentState());
        $this->assertEquals('订单 Label 打水印失败', $outboundOrder->refresh()->async_error);
    }
    /**
     * 测试状态错误
     */
    public function testStateError()
    {

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => \App\OutboundOrder::TYPE_CUSTOMER_LABEL
        ]);

        $data = [
            'error' => '出错', // @codingStandardsIgnoreLine
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'ids' => $outboundOrder->id,
            'orderId' => $outboundOrder->orderId,
            'boxCount' => 1,
            'labelMd5Suffix' => '',
            'sort_area' => OutboundOrder::SORT_AREA_RACK,
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        // 打水印出错状态码
        $this->assertEquals(-4, $code);
        $this->assertEquals('打水印失败，订单状态未确认，取消处理，错误订单：1', $outboundOrder->refresh()->async_error);
    }


    /**
     * 测试订单不存在
     */
    public function testOrderNotExists()
    {
        $data = [
            'ids' => '2', //不存在的订单id
            'orderId' => '2',
            'boxCount' => 1,
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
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
            'ids' => 'exception',
            'orderId' => '',
            'boxCount' => 0,
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals($code, -6);
    }

    /**
     * 测试正常
     * @group test3
     */
    public function testNotGetLock()
    {
        $data = [
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'ids' => '1',
            'orderId' => '1',
            'boxCount' => 1,
        ];

        \App\OutboundOrderBox::unsetEventDispatcher();

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 1,
            'orderId' => 1,
            'warehouse_id' => 1,
            'state' => 'confirming',
        ]);
        factory(OrderAddress::class)->create([
            'id' => 1,
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->label_image_url = 'http://www.baidu.com';
        $outboundOrder->save();

        Cache::lock('OutboundOrderLabelWatermarkLock' . $outboundOrder->id, 20)->get();

        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $code = $job->handle();
        $this->assertEquals(-5, $code);
    }

    /** 测试打水印异步任务失败
     * @group test3
     */
    public function testAsyncDealFailedJobs()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create();
        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOutboundOrder->save();
        $box = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskOutboundOrdersConfirm::makeNew($targets, factory(User::class)->make(), $originParams);
        $backendTaskDetails = $service->getDetails();

        $data = [
            'error' => '出错', // @codingStandardsIgnoreLine
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ],
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'backendTaskId' => $backendTaskDetails['id'],
            'boxCount' => 1,
            'labelMd5Suffix' => '',
            'sort_area' => OutboundOrder::SORT_AREA_RACK,
        ];
        $job = new OutboundOrderLabelWatermark(json_decode(json_encode($data)));
        $job->handle();
        $service = BackendTaskService::makeFromExisted($backendTaskDetails['id']);
        $backendTaskDetails = $service->getDetails();
        // 异步任务结果为打水印失败
        $this->assertEquals('订单 Label 打水印失败', $backendTaskDetails['failedDetails'][0]['error']);
        $this->assertEquals(1, $backendTaskDetails['failed_num']);
        // 检查订单 async_error
        $this->assertEquals('订单 Label 打水印失败', $bulkOutboundOrder->refresh()->async_error);
    }
}
// @codingStandardsIgnoreEnd
