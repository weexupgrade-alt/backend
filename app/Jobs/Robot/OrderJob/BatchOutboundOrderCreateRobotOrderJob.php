<?php

namespace App\Jobs\Robot\OrderJob;

use App\OutboundOrderPickingBatch;
use App\Helper;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Psr\Log\InvalidArgumentException;
use Throwable;

class BatchOutboundOrderCreateRobotOrderJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private $recipients;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(array $recipients)
    {
        $this->recipients = $recipients;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            /** @var OutboundOrderPickingBatch $batchOutboundOrder */
            $batchOutboundOrder = OutboundOrderPickingBatch::query()
                ->where('id', $this->recipients['batch_outbound_order_id'])
                ->firstOrFail();

            if (!$batchOutboundOrder->robot_job_created) {
                $batchOutboundOrder->createRobotOrderJob(
                    $this->recipients['admin_id'],
                    $this->recipients['isHold']
                );
            }

            // 创建完成后解锁
            Cache::forget('batch_create_robot_job_' . $batchOutboundOrder->id);
        } catch (\Throwable $th) {
            throw new Exception($th->getMessage());
        }
    }

    /**
     * 任务失败的处理过程
     * @param Exception $exception
     * @return never
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws Throwable
     * @throws Exception
     */
    public function failed(Exception $exception)
    {
        Helper::WriteLog('robot_order_job_queue', "create order job error：" . $exception->getMessage());
        // 失败后解锁
        Cache::forget('batch_create_robot_job_' . $this->recipients['batch_outbound_order_id']);
        throw $exception;
    }
}
