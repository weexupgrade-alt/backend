<?php

namespace Tests\old\Unit\Jobs\Kafka;

use App\BackendTask;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\old\TestCase;

class AdminBulkOutboundOrderPrintLabelsTest extends TestCase
{
    use DatabaseTransactions;

    public function testQueue()
    {
        Queue::fake();

        $taskHash = md5('AdminBulkOutboundOrderPrintLabels');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        AdminBulkOutboundOrderPrintLabels::dispatch($data);

        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderPrintLabels::class);
        Queue::assertPushed(AdminBulkOutboundOrderPrintLabels::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    public function testHandle()
    {
        Queue::fake();
        $taskHash = hash('sha256', 'AdminBulkOutboundOrderGetLabels');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
            'progress' => [
                'result' => 100
            ]
        ];


        $task = factory(BackendTask::class)->create([
            'params' => $data,
            'status' => BackendTask::STATUS_PROCESSING
        ]);

        $job = new AdminBulkOutboundOrderPrintLabels(json_decode(json_encode($data)));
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

        $this->expectException(\App\Exceptions\LogicException::class);
        $this->expectExceptionCode(400);

        $job = new AdminBulkOutboundOrderPrintLabels(json_decode(json_encode($data)));
        $job->handle();
    }
}
