<?php

namespace Tests\Unit\Jobs\Kafka;

use App\BulkOutboundOrder;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskBulkOutboundOrdersConfirm;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class AdminBulkOutboundOrderMarkBarcodesTimeoutTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '测试处理费用', // @codingStandardsIgnoreLine
                ],
            ]);
        });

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

        $taskHash = md5('OutboundOrderLabelWatermarkTimeout');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        OutboundOrderLabelWatermarkTimeout::dispatch($data);

        \Queue::assertPushed(OutboundOrderLabelWatermarkTimeout::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    /**
     * 测试正常
     */
    public function testHandle()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'http://www.baidu.com',
        ]);

        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');

        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Queue::fake();
        $this->expectExceptionMessage('打水印失败，重试上限，回滚为草稿，错误订单：' . $bulkOutboundOrder->orderId);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    public function testHandle2()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'http://www.baidu.com',
        ]);

        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');

        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Queue::fake();
        try {
            $job = new OutboundOrderLabelWatermarkTimeout($data);
            $job->handle();
        } catch (\Throwable) {
        }
        $bulkOutboundOrder->refresh();
        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());
    }


    /**
     * 测试重试
     */
    public function testRetry()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');

        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Queue::fake();
        // Cache::put('bulk_order_watermark_timeout_retry_times_'.$bulkOutboundOrder->orderId,5,10);
        $this->expectExceptionMessage('打水印失败，重试上限，回滚为草稿，错误订单：' . $bulkOutboundOrder->orderId);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    public function testRetry2()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');

        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Queue::fake();
        // Cache::put('bulk_order_watermark_timeout_retry_times_'.$bulkOutboundOrder->orderId,5,10);
        try {
            $job = new OutboundOrderLabelWatermarkTimeout($data);
            $job->handle();
        } catch (\Throwable) {
        }

        $this->assertStringContainsString(
            '重新发送打水印请求', // @codingStandardsIgnoreLine
            file_get_contents(storage_path('logs/kafka_outbound_order_watermark_timeout.log'))
        );
        $retryTimes = Cache::get('outbound_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId);
        $this->assertEquals(1, $retryTimes);
        $bulkOutboundOrder->refresh();
        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());
    }

     /**
     * 测试回滚为草稿
     */
    public function testRollback()
    {

        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);

        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');

        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Cache::put('outbound_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId, 5, 10);
        Queue::fake();
        $this->expectExceptionMessage('打水印失败，重试上限，回滚为草稿，错误订单：' . $bulkOutboundOrder->orderId);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    public function testRollback2()
    {

        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);

        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');

        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Cache::put('outbound_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId, 5, 10);
        Queue::fake();
        try {
            $job = new OutboundOrderLabelWatermarkTimeout($data);
            $code = $job->handle();
        } catch (\Throwable) {
        }
        $this->assertStringContainsString(
            '回滚为草稿', // @codingStandardsIgnoreLine
            file_get_contents(storage_path('logs/kafka_outbound_order_watermark_timeout.log'))
        );
        $bulkOutboundOrder->refresh();
        $this->assertEquals(BulkOutboundOrder::STATE_DRAFT, $bulkOutboundOrder->currentState());
    }


    /**
     * 测试订单不存在
     */
    public function testOrderNotExists()
    {
        $data = [
            'ids' => 2, //不存在的订单ID
            'orderId' => 'not_found'
        ];
        $this->expectExceptionMessage('未找到订单:2');
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    /**
     * 测试订单拿不到锁
     */
    public function testOrderCanNotGetLock()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);

        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');

        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Cache::lock('OutboundOrderLabelWatermarkLock' . $bulkOutboundOrder->id, 20)->get();

        $this->expectExceptionMessage('打水印失败，未获取到锁，取消处理，错误订单：1');
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    /**
     * 测试抛出异常
     */
    public function testException()
    {
        $data = [
            'ids' => 'exception',
            'orderId' => '',
        ];
        $this->expectExceptionMessage('出库订单打水印超时检查出错');
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }

    /**
     * 测试回滚为草稿
     */
    public function testAsyncDealFailedJobs()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');
        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, factory(User::class)->make(), $originParams);
        $backendTaskDetails = $service->getDetails();
        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'backendTaskId' => $backendTaskDetails['id'],
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];
        Cache::put('outbound_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId, 5, 10);
        $this->expectExceptionMessage('打水印失败，重试上限，回滚为草稿，错误订单：' . $bulkOutboundOrder->orderId);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }
    /**
     * 测试回滚为草稿
     */
    public function testAsyncDealFailedJobs2()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('confirming');
        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOutboundOrder->currentState());
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, factory(User::class)->make(), $originParams);
        $backendTaskDetails = $service->getDetails();
        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'backendTaskId' => $backendTaskDetails['id'],
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];
        Cache::put('outbound_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId, 5, 10);
        try {
            $job = new OutboundOrderLabelWatermarkTimeout($data);
            $job->handle();
        } catch (\Throwable $e) {
        }

        $this->assertStringContainsString(
            '回滚为草稿', // @codingStandardsIgnoreLine
            file_get_contents(storage_path('logs/kafka_outbound_order_watermark_timeout.log'))
        );
        $bulkOutboundOrder->refresh();
        $this->assertEquals(BulkOutboundOrder::STATE_DRAFT, $bulkOutboundOrder->currentState());
        $service = BackendTaskService::makeFromExisted($backendTaskDetails['id']);
        $backendTaskDetails = $service->getDetails();

        // 异步任务结果为打水印失败
        // $this->assertEquals('订单 Label 打水印超时失败', $backendTaskDetails['failedDetails'][0]['error']);
        // $this->assertEquals(1, $backendTaskDetails['failed_num']);
    }


    /**
     * 测试订单已经是草稿状态时，无需重试
     */
    public function testOrderIsDraft()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label',
            'label_image_url' => 'aaa',
        ]);

        $data = [
            'ids' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [],
            ],
        ];
        $this->expectExceptionMessage("打水印失败，订单状态为草稿，取消处理，错误订单：" . $bulkOutboundOrder->orderId);
        $job = new OutboundOrderLabelWatermarkTimeout($data);
        $job->handle();
    }
}
// @codingStandardsIgnoreEnd
