<?php

namespace App\Jobs\Charge;

use App\BulkOutboundOrder;
use App\Console\Commands\Sys\Charge\UnpaidOrderSchedules;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class UnpaidOrderJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 1800;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 1; // 超时以后不重试，避免重复处理

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var int
     */
    public $backoff = 70; //因为每次创建计划，都是一大批的，所以要考虑下，重试太快会不会造成后面的堵塞


    protected $userId;
    protected $scheduleId;
    protected $ordersList;
    protected $userKey;
    protected $chunkKey;
    protected $chunkCount;
    protected $chunkIndex;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $ordersList, $chunkIndex, $chunkKey, $chunkCount, $scheduleId)
    {
        $this->chunkIndex = $chunkIndex;
        $this->chunkKey = $chunkKey;
        $this->chunkCount = $chunkCount;
        $this->userId = $userId;
        $this->scheduleId = $scheduleId;
        $this->ordersList = $ordersList;
        $this->userKey = UnpaidOrderSchedules::$redisKey . '_' . $this->userId . '_remain_chunks';
    }

    /**
     * Execute the job.
     * @return int
     */
    public function handle()
    {
        $this->writeLog('job start');
        $userKeyExsits = Redis::exists($this->userKey);
        // 如果用户的 Key 不存在，表示用户在其它的任务里面已经受限
        if (!$userKeyExsits) {
            $this->writeLog('job aborted', ['reason' => 'user key not exists', 'user_key' => $this->userKey ]);
            return 0;
        }

        $total = count($this->ordersList);

        // 每次处理 1 个，避免单任务超时触发重试
        for ($i = 0; $i < 1 && !$this->ordersList->isEmpty(); $i++) {
            /** @var OutboundOrder $order */
            $order = $this->ordersList->shift();
            $orderInfo = ['order_id' => $order->orderId, 'order_index' => $i, 'remain_order_total' => $total];
            $this->writeLog('order start', ['order_info' => $orderInfo]);

            $userKeyExsits = Redis::exists($this->userKey);
            // 如果用户的 Key 不存在，表示用户在其它的任务里面已经受限
            if (!$userKeyExsits) {
                $this->writeLog('order aborted', ['reason' => 'user key not exists', 'user_key' => $this->userKey, 'order_info' => $orderInfo]);
                return 0;
            }

            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::find($order->id);
            }

            $order->refresh();
            if ($order->state != 'uncharged') {
                $this->writeLog('order aborted', ['reason' => 'order state not uncharged', 'order_state' => $order->state, 'order_info' => $orderInfo]);
                continue; // 不是未扣费状态，跳过
            }

            try {
                $order->runEvent('run_charge'); // 置为 charging 状态
            } catch (\Exception $e) {
                // 如果有抛出异常，那就是拿不到锁，那就是其他进程正在扣费，这里就不处理了
                $this->writeLog('order aborted', ['reason' => 'order cannot get lock', 'order_state' => $order->state, 'order_info' => $orderInfo]);
                continue;
            }

            try {
                $order->runCharge();
            } catch (\Exception $e) {
                $order->refresh();
                if ($order->canRunEvent('revert_charge')) {
                    $order->revertCharge($e->getMessage());  // 如果有抛出异常，因为前面已经置为 charging 状态，需要回滚状态为 uncharged ，
                }
                $errMsg = $e->getMessage();
                $this->writeLog('order charge failed', ['error' => $errMsg, 'order_info' => $orderInfo]);
                if (starts_with($errMsg, '余额或信用额度不足')) {  // @codingStandardsIgnoreLine
                    $panel = app('user_panel');
                    $panel->changeUserStatus($this->userId, 'limited');
                    $this->updateJobState(true);
                    $this->writeLog('user limited', ['order_info' => $orderInfo]);
                    // 用户受限后，剩余的订单无需继续处理
                    return 0;
                }
            }
            $this->writeLog('order finished', ['order_info' => $orderInfo]);
        }

        $this->writeLog("job finished");

        // 还有订单需要处理，递归创建新任务
        if (!$this->ordersList->isEmpty()) {
            $this->writeLog('next job dispatch', ['order_total' => count($this->ordersList), 'order_list' => $this->ordersList->pluck('orderId')->toArray()]);
            UnpaidOrderJob::dispatch($this->userId, $this->ordersList, $this->chunkIndex, $this->chunkKey, $this->chunkCount, $this->scheduleId)->onQueue('unpaid-orders');
            return 0;
        }
        // 全部完成，更新用户任务
        $this->updateJobState();

        return 0;
    }

    public function retryUntil()
    {
        return now()->addSeconds(1800);
    }

    private function writeLog($action, $data = null)
    {
        $logArr['action'] = $action;
        if ($data) {
            $logArr['data'] = $data;
        }
        /** @phpstan-ignore-next-line */
        $logArr['job_info'] = ['schedule_id' => $this->scheduleId, 'job_id' => $this->job ? $this->job->getJobId() : null, 'user_id' => $this->userId,  'chunk_key' => $this->chunkKey, 'chunk_index' => $this->chunkIndex, 'chunk_count' => $this->chunkCount];
        Helper::writeLog('unpaid-outbound-order-charge-job', json_encode($logArr));
    }

    public function failed($exception)
    {
        $errMsg = $exception->getMessage();

        $this->writeLog('job failed', ['error' => $errMsg]);

        if (starts_with($errMsg, '余额或信用额度不足')) {  // @codingStandardsIgnoreLine
            $panel = app('user_panel');
            $panel->changeUserStatus($this->userId, 'limited');
            $this->updateJobState(true);
            $this->writeLog('user limited', ['error' => $errMsg]);
            $this->writeLog("userId {$this->userId} change state to limited");
        } else {
            $this->updateJobState();
        }
    }

    private function updateJobState($limited = false)
    {
        $this->writeLog('update user job state', ['limited' => $limited]);

        $key = UnpaidOrderSchedules::$redisKey . '_outbound';
        $userKeyExists = Redis::exists($this->userKey);
        // 如果 userKey 不存在，说明其它 Job 已经将用户状态改为 limited
        if (!$userKeyExists) {
            $this->writeLog('update user job state failed', ['reason' => 'user key not exists', 'user_key' => $this->userKey]);
            return;
        }

        Cache::lock($key . '_lock')->block(5, function () use ($key, $limited) {
            $jobStatus = Redis::get($key);
            $jobStatus = json_decode($jobStatus, true);
            $this->writeLog('check user job state', ['job_status' => $jobStatus]);

            // 用户受限
            if ($limited) {
                $chunks = 0;
                // 并发情况下，可能会存入多个，检查是否已经存在
                if (!in_array($this->userId, $jobStatus['limited'])) {
                    $jobStatus['limited'][] = $this->userId;
                }
            } else {
                $chunks = Redis::get($this->userKey);
                if ($chunks > 0) {
                    $chunks = $chunks - 1;  /** @phpstan-ignore-line */
                    Redis::set($this->userKey, $chunks);
                } else {
                    $chunks = 0;
                }
            }

            if ($chunks <= 0 && !in_array($this->userId, $jobStatus['finished'])) {
                Redis::del($this->userKey);
                $jobStatus['finished'][] = $this->userId;
                Redis::set($key, json_encode($jobStatus));
                $this->writeLog('user job state updated success', ['remain_chunks' => $chunks,'job_status' => $jobStatus]);
            } else {
                $this->writeLog('user job state not updated', ['remain_chunks' => $chunks,'job_status' => $jobStatus]);
            }

            if (count($jobStatus['created']) == count($jobStatus['finished'])) {
                $this->finishNotify($jobStatus['created'], $jobStatus['finished'], $jobStatus['limited']);
            }
        });
    }

    public function finishNotify($users, $finished, $limited)
    {
        $usersTotal = count($users);
        $finishedTotal = count($finished);
        $limitedTotal = count($limited);

        // @codingStandardsIgnoreStart
        $msg = "【未扣费订单-执行结果】\n\n";
        $msg .= "共创建：{$usersTotal}个；\n已完成：{$finishedTotal}个；\n已受限：{$limitedTotal}个；\n\n";
        $msg .= "执行受限的用户ID：\n";
        $level = Feishu::LEVEL_INFO;
        if ($limitedTotal == 0) {
            $msg .= "无\n";
        } else {
            foreach ($limited as $user) {
                $msg .= "{$user} \n";
            }
        }
        $msg .= "\n";
        $msg .= "已完成的用户ID：\n";
        if ($finishedTotal == 0) {
            $msg .= "无\n";
        } else {
            foreach ($users as $user) {
                $msg .= "{$user} \n";
            }
        }

        if ($finishedTotal != $usersTotal) {
            $level = Feishu::LEVEL_ERROR;
        }

        $this->writeLog("feishu notify", ['msg' => $msg]);
        $notify = new NotifyServer();
        $notify->sendInfo($msg, [Feishu::TAG_CHARGE, Feishu::TAG_OUTBOUND_ORDER], $level, true);
        // @codingStandardsIgnoreEnd
        Redis::expire(UnpaidOrderSchedules::$redisKey . '_outbound', 60);

        return $msg;
    }
}
