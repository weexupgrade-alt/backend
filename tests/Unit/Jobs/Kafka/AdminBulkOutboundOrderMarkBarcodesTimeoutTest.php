<?php

namespace Tests\Unit\Jobs\Kafka;

use Tests\FeatureTestCase;
use App\BulkOutboundOrder;
use Database\Seeders\TestingSeeder;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodesTimeout;
use App\Services\BackendTask\BackendTaskService;
use App\Services\BackendTask\BTaskBulkOutboundOrdersConfirm;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use App\User;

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
                    'chinese_name' => '测试处理费用',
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

        $taskHash = md5('AdminBulkOutboundOrderMarkBarcodesTimeout');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        AdminBulkOutboundOrderMarkBarcodesTimeout::dispatch($data);

        \Queue::assertPushed(AdminBulkOutboundOrderMarkBarcodesTimeout::class, function ($job) use ($taskHash) {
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
            'state' => 'draft',
            'order_type' => 'customer_label'
        ]);


        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'aaa',
            'delivery_id' => $delivery->id,
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('to_lock_and_sort');

        $this->assertEquals(BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY, $bulkOutboundOrder->currentState());

        $data = [
            'dataId' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        $job = new AdminBulkOutboundOrderMarkBarcodesTimeout($data);
        $code = $job->handle();

        $this->assertEquals($code, -2);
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
            'order_type' => 'customer_label'
        ]);


        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'aaa',
            'delivery_id' => $delivery->id,
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('to_lock_and_sort');

        $this->assertEquals(BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY, $bulkOutboundOrder->currentState());

        $data = [
            'dataId' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        // Cache::put('bulk_order_watermark_timeout_retry_times_'.$bulkOutboundOrder->orderId,5,10);
        $job = new AdminBulkOutboundOrderMarkBarcodesTimeout($data);
        $code = $job->handle();
        $this->assertStringContainsString(
            '重新发送打水印请求',
            file_get_contents(storage_path('logs/kafka_bulk_outbound_order_watermark_timeout.log'))
        );
        $retryTimes = Cache::get('bulk_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId);
        $this->assertEquals(1, $retryTimes);
        $this->assertEquals($code, -2);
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
            'order_type' => 'customer_label'
        ]);


        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'aaa',
            'delivery_id' => $delivery->id,
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('to_lock_and_sort');

        $this->assertEquals(BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY, $bulkOutboundOrder->currentState());

        $data = [
            'dataId' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Cache::put('bulk_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId, 5, 10);
        $job = new AdminBulkOutboundOrderMarkBarcodesTimeout($data);
        $code = $job->handle();
        $this->assertStringContainsString(
            '回滚为草稿',
            file_get_contents(storage_path('logs/kafka_bulk_outbound_order_watermark_timeout.log'))
        );
        $this->assertEquals($code, -2);
        $bulkOutboundOrder->refresh();
        $this->assertEquals(BulkOutboundOrder::STATE_DRAFT, $bulkOutboundOrder->currentState());
    }


    /**
     * 测试订单不存在
     */
    public function testOrderNotExists()
    {
        $data = [
            'dataId' => 2, //不存在的订单ID
            'orderId' => 'not_found'
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodesTimeout($data);
        $code = $job->handle();
        $this->assertEquals($code, -1);
    }

    /**
     * 测试订单拿不到锁
     */
    public function testOrderCanNotGetLock()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label'
        ]);


        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'aaa',
            'delivery_id' => $delivery->id,
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('to_lock_and_sort');

        $this->assertEquals(BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY, $bulkOutboundOrder->currentState());

        $data = [
            'dataId' => $bulkOutboundOrder->id,
            'orderId' => $bulkOutboundOrder->orderId,
            'result' => [
                'files' => [
                    [
                        'oss' => 'http://www.baidu.com',
                    ]
                ],
            ]
        ];

        Cache::lock('AdminBulkOutboundOrderMarkBarcodesLock' . $bulkOutboundOrder->orderId, 20)->get();

        $job = new AdminBulkOutboundOrderMarkBarcodesTimeout($data);
        $code = $job->handle();

        $this->assertEquals($code, -3);
    }

    /**
     * 测试抛出异常
     */
    public function testException()
    {
        $data = [
            'dataId' => 'exception',
            'orderId' => '',
        ];
        $job = new AdminBulkOutboundOrderMarkBarcodesTimeout($data);
        $code = $job->handle();
        $this->assertEquals($code, -4);
    }

    /**
     * 测试回滚为草稿
     */
    public function testAsyncDealFailedJobs()
    {
        $bulkOutboundOrder = factory(\App\BulkOutboundOrder::class)->create([
            'id' => 1,
            'state' => 'draft',
            'order_type' => 'customer_label'
        ]);
        $delivery = factory(\App\BulkOutboundOrderDelivery::class)->create([
            'id' => 1,
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $box = factory(\App\BulkOutboundOrderDeliveryBox::class)->create([
            'id' => 1,
            'label_image_url' => 'aaa',
            'delivery_id' => $delivery->id,
        ]);
        $bulkOutboundOrder->refresh();
        $bulkOutboundOrder->runEvent('to_lock_and_sort');
        $this->assertEquals(BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY, $bulkOutboundOrder->currentState());
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, factory(User::class)->make(), $originParams);
        $backendTaskDetails = $service->getDetails();
        $data = [
            'dataId' => $bulkOutboundOrder->id,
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
        Cache::put('bulk_order_watermark_timeout_retry_times_' . $bulkOutboundOrder->orderId, 5, 10);
        $job = new AdminBulkOutboundOrderMarkBarcodesTimeout($data);
        $code = $job->handle();
        $this->assertStringContainsString(
            '回滚为草稿',
            file_get_contents(storage_path('logs/kafka_bulk_outbound_order_watermark_timeout.log'))
        );
        $this->assertEquals($code, -2);
        $bulkOutboundOrder->refresh();
        $this->assertEquals(BulkOutboundOrder::STATE_DRAFT, $bulkOutboundOrder->currentState());
        $service = BackendTaskService::makeFromExisted($backendTaskDetails['id']);
        $backendTaskDetails = $service->getDetails();

        // 异步任务结果为打水印失败
        // $this->assertEquals('订单 Label 打水印超时失败', $backendTaskDetails['failedDetails'][0]['error']);
        // $this->assertEquals(1, $backendTaskDetails['failed_num']);
    }
}
