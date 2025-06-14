<?php

namespace App\Jobs\HybridPicking;

use App\Helper;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Psr\Log\InvalidArgumentException;
use Throwable;

class HybridPickingCallbackJob implements ShouldQueue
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
            /** @var HybridPickingOrderJob $hybridPickingOrderJob */
            $hybridPickingOrderJob = HybridPickingOrderJob::query()
                ->withTrashed()
                ->where('id', $this->recipients['hybrid_picking_order_job_id'])
                ->firstOrFail();

            /** @var HybridPickingOrderJobEventLog $hybridPickingOrderJobEventLog */
            $hybridPickingOrderJobEventLog = HybridPickingOrderJobEventLog::query()->find($this->recipients['hybridPickingOrderJobEventLogId']);
            $hybridPickingOrderJob->jobCallback(
                $this->recipients['requestData'],
                $hybridPickingOrderJobEventLog
            );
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
        Helper::WriteLog('hybrid_picking_order_job_queue', "order job callback error：" . $exception->getMessage());
        throw $exception;
    }
}
