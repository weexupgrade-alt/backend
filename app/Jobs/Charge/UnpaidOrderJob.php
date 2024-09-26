<?php

namespace App\Jobs\Charge;

use App\BulkOutboundOrder;
use App\Console\Commands\Sys\Charge\UnpaidOrderSchedules;
use App\Helper;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;
use App\Console\Commands\Sys\Charge\UnpaidOutboundOrders;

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
    public $tries = 2;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var int
     */
    public $backoff = 70; //因为每次创建计划，都是一大批的，所以要考虑下，重试太快会不会造成后面的堵塞


    protected $userId;
    protected $ordersList;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $ordersList)
    {
        $this->userId = $userId;
        $this->ordersList = $ordersList;
    }

    /**
     * Execute the job.
     * @return int
     */
    public function handle()
    {

        $this->writeLog('start');
        $this->writeLog('user id : ' . $this->userId);
        $this->writeLog('order list ' . json_encode($this->ordersList->pluck('orderId')->toArray()));

        /** @var OutboundOrder $order */
        foreach ($this->ordersList as $order) {
            if ($order->isBulkOrder()){
                $order = BulkOutboundOrder::find($order->id);
            }
            $this->writeLog('orderId: ' . $order->orderId . ' start');
            try {
                $order->runCharge();
            } catch (\Exception $e) {
                $errMsg = $e->getMessage();
                $this->writeLog("charge failed " . $errMsg);
                if (starts_with($errMsg, '余额或信用额度不足')) {
                    $panel = app('user_panel');
                    $panel->changeUserStatus($this->userId, 'limited');
                    $this->updateJobState(true);
                    $this->writeLog("userId {$this->userId} change state to limited");
                    // 用户受限后，剩余的订单无需继续处理
                    return 0;
                }
            }
            $this->writeLog('orderId: ' . $order->orderId . ' finished');
        }

        $this->updateJobState();
        return 0;
    }

    private function writeLog($log)
    {
        Helper::WriteLog('unpaid-outbound-order-charge-job', $log);
    }

    public function failed($exception)
    {
        $errMsg = $exception->getMessage();
        $this->writeLog("charge failed " . $errMsg);

        if (starts_with($errMsg, '余额或信用额度不足')) {
            $panel = app('user_panel');
            $panel->changeUserStatus($this->userId, 'limited');
            $this->updateJobState(true);
            $this->writeLog("userId {$this->userId} change state to limited");
        } else {
            $this->updateJobState();
        }
    }

    private function updateJobState($limited = false)
    {
        $key = UnpaidOrderSchedules::$redisKey . '_outbound';

        Cache::lock($key . '_lock')->block(5, function () use ($key, $limited) {
            $jobStatus = Redis::get($key);
            $jobStatus = json_decode($jobStatus, true);
            if ($limited) {
                $jobStatus['limited'][] = $this->userId;
            }
            $jobStatus['finished'][] = $this->userId;
            Redis::set($key, json_encode($jobStatus));

            $this->writeLog("job status : " . json_encode($jobStatus));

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

        $this->writeLog("feishu notify : {$msg}");
        $notify = new NotifyServer();
        $notify->sendInfo($msg, [Feishu::TAG_CHARGE, Feishu::TAG_OUTBOUND_ORDER], $level, true);
        return $msg;
    }
}
