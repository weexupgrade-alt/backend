<?php

namespace App\Jobs\Robot\OrderJob;

use App\Helper;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Psr\Log\InvalidArgumentException;
use Throwable;

class RobotOrderJobCallbackJob implements ShouldQueue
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
            /** @var RobotOrderJob $robotOrderJob */
            $robotOrderJob = RobotOrderJob::query()
                ->withTrashed()
                ->where('id', $this->recipients['robot_order_job_id'])
                ->firstOrFail();

            $robotOrderJob->robotCallback(
                $this->recipients['requestData'],
                RobotEventLog::query()->find($this->recipients['robotEventLogId'])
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
        Helper::WriteLog('robot_order_job_queue', "order job callback error：" . $exception->getMessage());
        throw $exception;
    }
}
