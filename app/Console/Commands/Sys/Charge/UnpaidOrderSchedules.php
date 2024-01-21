<?php

namespace App\Console\Commands\Sys\Charge;

use App\OutboundOrder;
use App\BulkOutboundOrder;
use App\Helper;
use App\Services\Notify\Feishu;
use Illuminate\Console\Command;
use App\Services\Notify\NotifyServer;
use Illuminate\Support\Facades\Redis;
use App\Exceptions\LogicException;
use App\Jobs\Charge\UnpaidOrderJob;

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
    protected $signature = 'sys:charge:unpaid-orders-schedule {--type=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '对扣费失败的小包和大宗出库订单定时执行扣费';


    public static $time = '16:00'; //每天16点执行

    public $userTotal = 0; //用户总数

    public $orderTotal = 0; //订单总数

    public $userInactiveTotal = 0; //用户不是正常活跃状态的总数

    public $jobTotal = 0; //任务总数

    public static $redisKey = 'unpaid-orders-charge-schedule'; //redis key

    public $type = '';



    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct($type = '')
    {
        parent::__construct();
        $this->type = $type;
    }

    /**
     * Execute the console command.
     * @throws LogicException
     * @return mixed
     */
    public function handle()
    {

        if ($this->type == '') {
            $this->type = $this->option('type');
        }

        switch ($this->type) {
            default:
            case 'outbound':
                $unpaidOrders = OutboundOrder::query()->where('state', OutboundOrder::STATE_UNCHARGED)->get();
                break;
            case 'bulk':
                $unpaidOrders = BulkOutboundOrder::query()->where('state', OutboundOrder::STATE_UNCHARGED)->get();
                break;
        }

        $this->writeLog('start');

        $this->orderTotal = count($unpaidOrders);
        $this->writeLog('orders total:' . $this->orderTotal);

        $users = $unpaidOrders->pluck('user_id')->unique()->toArray();
        $this->writeLog('users list :' . json_encode($users));

        $this->userTotal = count($users);

        $panel = app('user_panel');

        // 已创建的任务
        $created = [];
        foreach ($users as $userId) {
            //检查用户面板的用户状态
            $userData = $panel->getUser($userId);
            //用户不是正常活跃状态，不执行扣费
            if ($userData['status'] != 'active') {
                $this->userInactiveTotal++;
                $this->writeLog('user ' . $userId . ' is not active ');
                continue;
            }
            $created[] = $userId;
            $orders = $unpaidOrders->where('user_id', $userId);
            $this->jobTotal++;
            $this->writeLog('user ' . $userId . ' job dispatch ');
            $this->writeLog('user orders:' . json_encode($orders->pluck('orderId')->toArray()));
            UnpaidOrderJob::dispatch($this->type, $userId, $orders);
        }

        $this->initJobStatus($created);
        $this->notify();
        $this->writeLog('end');


        return 0;
    }

    /**
     * 写日志
     * @param $log
     * @return void
     */
    private function writeLog($log)
    {
        Helper::writeLog('unpaid-' . $this->type . '-orders-create-job', $log);
    }

    /**
     * 初始化任务状态
     * @param $created
     * @return void
     */
    private function initJobStatus($created)
    {

        $this->writeLog('start init job status');
        $jobStatus = ['created' => $created,  'finished' => [], 'limited' => []];
        $this->writeLog('job status:' . json_encode($jobStatus));
        Redis::set(self::$redisKey . '_' . $this->type, json_encode($jobStatus));
        $this->writeLog('finish init job status');
    }

    /**
     * 发送飞书通知
     * @return void
     */
    private function notify()
    {
        $typeText = $this->type == 'outbound' ? '小包' : '大宗';
        $msg = "【" . $typeText . "未扣费订单-任务分发】\n";
        $msg .= "未扣费订单总数：" . $this->orderTotal . ";\n";
        $msg .= "用户总数：" . $this->userTotal . ";\n";
        $msg .= "非正常状态用户数（跳过）：" . $this->userInactiveTotal . ";\n";
        $msg .= "已分发的任务总数：" . $this->jobTotal . ";\n";
        $this->writeLog("feishu notify：\n{$msg}");
        $notify = new NotifyServer();
        $notify->sendInfo($msg, [
            Feishu::TAG_CHARGE,
            Feishu::TAG_USER,
            Feishu::TAG_OUTBOUND_ORDER,
        ], Feishu::LEVEL_INFO, true);
    }
}
