<?php

namespace App\Jobs\Robot;

use App\Helper;
use App\Models\RobotEventLog;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Psr\Log\InvalidArgumentException;
use Throwable;

class RobotEventLogUpdateJob implements ShouldQueue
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
            /** @var RobotEventLog $robotOrderJob */
            $robotEventLog = RobotEventLog::query()
                ->where('id', $this->recipients['id'])
                ->firstOrFail();

            $updateDatas = $this->recipients['update_datas'] ?? [];

            foreach ($updateDatas as $key => $updateData) {
                $robotEventLog->$key = $updateData;
            }
            $robotEventLog->save();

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
        Helper::WriteLog('robot_event_log_queue', "robot event log update error：" . $exception->getMessage());
        throw $exception;
    }
}
