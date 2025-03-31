<?php

namespace App\Jobs\OutboundOrderPicking;

use App\Helper;
use App\OutboundOrderPickingBatch;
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

class OutboundOrderPickingBatchCreateOrderJob implements ShouldQueue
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
                ->where('id', $this->recipients['outbound_order_picking_batch_id'])
                ->firstOrFail();

            if (!$batchOutboundOrder->hybrid_job_created) {
                $batchOutboundOrder->createOutboundOrderJob(
                    $this->recipients['admin_id'],
                );
            }

            // 创建完成后解锁
            Cache::forget('batch_create_hybrid_job_' . $batchOutboundOrder->id);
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
        Helper::WriteLog('outbound_order_job_queue', "create hybrid order job error：" . $exception->getMessage());
        // 失败后解锁
        Cache::forget('batch_create_hybrid_job_' . $this->recipients['outbound_order_picking_batch_id']);
        throw $exception;
    }
}
