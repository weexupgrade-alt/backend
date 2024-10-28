<?php

namespace App\Jobs\Kafka;

use App\Jobs\Kafka\KafkaJob;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Kafka异步任务-小包出库批量打印标签
 */

class AdminBatchOutboundOrderPrintLabels extends KafkaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $data;
    public const MAX_ORDERS = 3000; // 最大订单数，临界值是3300个订单，超过3300个订单会报错 Broker: Message size too large.

    /**
     * Create a new job instance.
     *
     * @param $taskId
     */
    public function __construct($data)
    {
        $this->data = $data;
        $this->onConnection('kafka')->onQueue('file-service');
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $this->handleBackendTask();
    }
}
