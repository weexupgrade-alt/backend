<?php

namespace App\Console\Commands\Sys\Charge;

use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Charge\UnpaidOrderJob;
use App\OutboundOrder;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * 对扣费失败的小包或大宗出库订单定时进行扣费操作
 * 扣费失败后对将用户的状态改为受限
 * https://github.com/zipto/backend-app/issues/1471
 */
class UnpaidOrderSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:charge:unpaid-orders-schedule';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '对扣费失败的小包和大宗出库订单定时执行扣费';//@codingStandardsIgnoreLine

    public $scheduleId = null;

    public static $time = '16:00'; //每天16点执行

    public $userTotal = 0; //用户总数

    public $orderTotal = 0; //订单总数

    public $userInactiveTotal = 0; //用户不是正常活跃状态的总数

    public $jobTotal = 0; //任务总数

    public static $redisKey = Helper::REDIS_KEY_PREFIX . 'unpaid-orders-charge-schedule'; //redis key


    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     * @throws LogicException
     * @return mixed
     */
    public function handle()
    {
        $scheduleKey = self::$redisKey . '_outbound';
        if (Redis::exists($scheduleKey)) {
            $this->error('计划已经创建，请勿重复创建');//@codingStandardsIgnoreLine
            return 0;
        }

        $this->scheduleId = $this->getScheduleId();
        $this->writeLog('start');

        $unpaidOrders = OutboundOrder::query()->where('state', OutboundOrder::STATE_UNCHARGED)->get();
        $users = $unpaidOrders->pluck('user_id')->unique()->toArray();

        $this->orderTotal = count($unpaidOrders);
        $this->userTotal = count($users);

        $this->writeLog('schedule count', ['order_total' => $this->orderTotal, 'user_total' => $this->userTotal, 'user_list' => $users]);

        $panel = app('user_panel');

        // 已创建的任务
        $created = [];
        foreach ($users as $userId) {
            $this->writeLog('user start', ['user_id' => $userId]);
            //检查用户面板的用户状态
            $userData = $panel->getUser($userId);
            $this->writeLog('get user state', ['user_id' => $userId, 'status' => $userData['status']]);

            //用户不是正常活跃状态，不执行扣费
            if ($userData['status'] != 'active') {
                $this->userInactiveTotal++;
                $this->writeLog('user skiped', ['user_id' => $userId, 'skip_reason' => 'user state is not active']);
                continue;
            }

            $created[] = $userId;
        }

        if (!empty($created)) {
            $this->initJobStatus($created);
        }

        foreach ($created as $userId) {
            $orders = $unpaidOrders->where('user_id', $userId);

            // 按产品 ID 划分任务
            $chunks = $orders->groupBy(function ($order) {
                return $order->hasManyItems->first()->commodity_id;
            });
            $chunkCount = count($chunks);
            $this->setUserChunks($userId, $chunkCount);
            $this->writeLog('create user job', ['user_id' => $userId, 'user_order_total' => count($orders), 'chunk_count' => $chunkCount]);

            $chunkIndex = 0;
            foreach ($chunks as $chunkKey => $orders) {
                $this->jobTotal++;
                $chunkIndex++;
                UnpaidOrderJob::dispatch($userId, $orders, $chunkIndex, $chunkKey, $chunkCount, $this->scheduleId)->onQueue('unpaid-orders');
                $ordersList = $orders->pluck('orderId')->toArray();
                $this->writeLog('job dispatched', ['user_id' => $userId, 'chunk_key' => $chunkKey, 'chunk_index' => $chunkIndex, 'chunk_count' => $chunkCount, 'chunk_order_total' => count($ordersList), 'orders_list' => $ordersList]);
            }
        }

        $this->notify();
        $this->writeLog('end');


        return 0;
    }

    /**
     * 记录用户的剩余任务分片数，过期时间 6 个小时
     * @param $userId
     * @param $chunksCount
     * @return void
     */
    public function setUserChunks($userId, $chunksCount)
    {
        Redis::setex(self::$redisKey . '_' . $userId . '_remain_chunks', 3600 * 6, $chunksCount);
    }

    /**
     * 获取计划ID
     * @return string
     */
    public function getScheduleId()
    {
        return Str::uuid();
    }

    /**
     * 记录日志
     * @param $log
     * @return void
     */
    private function writeLog($action, $data = null)
    {
        $logArr = [];
        $logArr['schedule_id'] = $this->scheduleId;
        $logArr['action'] = $action;
        if ($data) {
            $logArr['data'] = $data;
        }
        Helper::writeLog('unpaid-outbound-orders-create-job', json_encode($logArr));
    }

    /**
     * 初始化任务状态
     * @param $created
     * @return void
     */
    private function initJobStatus($created)
    {
        $jobStatus = ['created' => $created,  'finished' => [], 'limited' => []];
        Redis::set(self::$redisKey . '_outbound', json_encode($jobStatus));
        $this->writeLog('init job status', ['job_status' => $jobStatus]);
    }

    /**
     * 发送飞书通知
     * @return void
     */
    private function notify()
    {
        //@codingStandardsIgnoreStart
        $msg = "【未扣费订单-任务分发】\n";
        $msg .= "未扣费订单总数：" . $this->orderTotal . ";\n";
        $msg .= "用户总数：" . $this->userTotal . ";\n";
        $msg .= "非正常状态用户数（跳过）：" . $this->userInactiveTotal . ";\n";
        $msg .= "已分发的任务总数：" . $this->jobTotal . ";\n";
        //@codingStandardsIgnoreEnd
        $this->writeLog("feishu notify", ['notify_msg' => $msg]);
        $notify = new NotifyServer();
        $notify->sendInfo($msg, [
            Feishu::TAG_CHARGE,
            Feishu::TAG_USER,
            Feishu::TAG_OUTBOUND_ORDER,
        ], Feishu::LEVEL_INFO, true);
    }
}
