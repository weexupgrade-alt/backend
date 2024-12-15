<?php

namespace App\Jobs\Robot\PutawayJob;

use App\Helper;
use App\Models\RobotPutawayJob;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Psr\Log\InvalidArgumentException;
use Throwable;

class RobotPutawayJobCallbackJob implements ShouldQueue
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
        /** @var RobotPutawayJob $putawayJob */
        $putawayJob = RobotPutawayJob::query()
                    ->where('id', $this->recipients['JobId'])
                    ->withTrashed()
                    ->firstOrFail();
        try {
            $putawayJob->jobCallBackHandle($this->recipients);
        } catch (Throwable $th) {
            $message = $th->getMessage();
            $putawayJob->error_message = str_limit($message, 255);
            if ($this->recipients['EventType'] == 'PUTCOMPLETE') {
                $putawayJob->runEvent('unfinish');
            } else {
                $putawayJob->jobUpdated('fail');
            }
            throw new Exception($message);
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
        Helper::WriteLog('robot_putaway_job_queue', "putaway job callback error：" . $exception->getMessage());
        throw $exception;
    }
}
