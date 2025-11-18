<?php

namespace Tests\old\Unit\Jobs\Kafka;

use App\BackendTask;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\old\TestCase;

class AdminBulkOutboundOrderGetLabelsTest extends TestCase
{
    use DatabaseTransactions;

    public function testQueue()
    {
        Queue::fake();

        $taskHash = md5('AdminBulkOutboundOrderGetLabels');

        $data = [
            'taskHash' => $taskHash,
            'fileUrls' => [
                'http://www.baidu.com',
                'http://www.google.com',
            ],
        ];

        AdminBulkOutboundOrderGetLabels::dispatch($data);

        Queue::assertPushedOn('file-service', AdminBulkOutboundOrderGetLabels::class);
        Queue::assertPushed(AdminBulkOutboundOrderGetLabels::class, function ($job) use ($taskHash) {
            return $job->data['taskHash'] === $taskHash;
        });
    }

    public function testHandle()
    {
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

        $job = new AdminBulkOutboundOrderGetLabels(json_decode(json_encode($data)));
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

        $job = new AdminBulkOutboundOrderGetLabels(json_decode(json_encode($data)));
        $job->handle();
    }
}
