<?php

namespace Tests\old\Unit\Jobs\Kafka;

use App\BackendTask;
use App\Jobs\Kafka\AdminBatchOutboundOrderBulkPrintLabels;
use App\OutboundOrderPickingBatch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\old\TestCase;

class AdminBatchOutboundOrderBulkPrintLabelsTest extends TestCase
{
    use DatabaseTransactions;

    public function testQueue()
    {
        Queue::fake();

        $taskHash = md5('AdminBatchOutboundOrderBulkPrintLabels');
        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        AdminBatchOutboundOrderBulkPrintLabels::dispatch($data);

        Queue::assertPushedOn('file-service', AdminBatchOutboundOrderBulkPrintLabels::class);
        Queue::assertPushed(AdminBatchOutboundOrderBulkPrintLabels::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    public function testHandle()
    {
        $taskHash = hash('sha256', 'AdminBatchOutboundOrderBulkPrintLabels');
        $batch = factory(OutboundOrderPickingBatch::class)->create();
        $data = [
            'ids' => $batch->id,
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
            'progress' => [
                'result' => 100
            ],
            'result' => [
                'pdf' => [
                    'oss' => 'http://baidu.com'
                ]
            ]
        ];


        $task = factory(BackendTask::class)->create([
            'params' => $data,
        ]);

        $job = new AdminBatchOutboundOrderBulkPrintLabels(json_decode(json_encode($data)));
        $job->handle();

        $this->assertEquals(BackendTask::STATUS_ENDED, $task->fresh()->status);
        $this->assertEquals(count($data['fileUrls']), $task->fresh()->succeed_num);
        $this->assertEquals(count($data['fileUrls']), $task->fresh()->progress_current);
    }

    public function testTaskNotExists()
    {
        $taskHash = hash('sha256', 'not exists');

        $data = [
            'taskHash' => $taskHash,
        ];


        $job = new AdminBatchOutboundOrderBulkPrintLabels(json_decode(json_encode($data)));
        $job->handle();

        $this->assertStringContainsString(
            "task not found",
            file_get_contents(storage_path('logs/kafka_bulk_outbound_order_create_batch.log'))
        );
    }

    public function testBatchNotExists()
    {
        $taskHash = hash('sha256', 'AdminBatchOutboundOrderBulkPrintLabels');
        $batch = factory(OutboundOrderPickingBatch::class)->create();
        $data = [
            'ids' => $batch->id,
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
            'progress' => [
                'result' => 100
            ],
            'result' => [
                'pdf' => [
                    'oss' => 'http://baidu.com'
                ]
            ]
        ];

        $batch->delete();
        $task = factory(BackendTask::class)->create([
            'params' => $data,
        ]);

        $job = new AdminBatchOutboundOrderBulkPrintLabels(json_decode(json_encode($data)));
        $job->handle();

        $this->assertStringContainsString(
            "print success but deleted",
            file_get_contents(storage_path('logs/kafka_bulk_outbound_order_create_batch.log'))
        );
    }

    public function testBatchNotExistsAndError()
    {
        $taskHash = hash('sha256', 'AdminBatchOutboundOrderBulkPrintLabels');
        $batch = factory(OutboundOrderPickingBatch::class)->create();
        $data = [
            'error' => 'error',
            'ids' => $batch->id,
            'taskHash' => $taskHash,
        ];

        $batch->delete();
        $task = factory(BackendTask::class)->create([
            'params' => $data,
        ]);

        $job = new AdminBatchOutboundOrderBulkPrintLabels(json_decode(json_encode($data)));
        $job->handle();

        $this->assertStringContainsString(
            "print error but deleted",
            file_get_contents(storage_path('logs/kafka_bulk_outbound_order_create_batch.log'))
        );
    }
}
