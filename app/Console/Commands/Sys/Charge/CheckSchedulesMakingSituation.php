<?php

namespace App\Console\Commands\Sys\Charge;

use App\BackendTask;
use App\ChargeSchedules;
use App\Helper;
use App\Services\BackendTask\BTaskAdminBulkPutCommodityBatchCharge;
use App\Services\BackendTask\BTaskAdminBulkTransportStorageHistoryCharge;
use App\Services\BackendTask\BTaskAdminCommodityStorageCharge;
use App\Services\BackendTask\BTaskAdminReturnBulkStorageHistoryCharge;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\ChargeScheduleNotify;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class CheckSchedulesMakingSituation extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:charge:check-schedules-making-situation {--symbol=""}';

    //sample: php artisan sys:charge:check-schedules-making-situation  --symbol='2022-03-22'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查扣费计划队列情况、解锁等。';

    protected $scheduleSymbol;


    public static function unLockNotifiedKey($lockType)
    {
        return 'LOCK_CHECK:' . $lockType . ':unLockNotified';
    }

    public static function lockCheckTypes()
    {
        return [
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING => [
                ScheduleServer::TYPE_COMMODITY_STORAGE
            ],
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING => [
                ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY,
                ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY,
                //大小包合并，储位费合并到ScheduleServer::TYPE_COMMODITY_STORAGE
                //ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH,
            ],
        ];
    }

    public static function scheduleTypeMapBTaskType()
    {
        return [
            ScheduleServer::TYPE_COMMODITY_STORAGE => BTaskAdminCommodityStorageCharge::TYPE,
            ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY => BTaskAdminReturnBulkStorageHistoryCharge::TYPE,
            ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY => BTaskAdminBulkTransportStorageHistoryCharge::TYPE,
            //大小包合并，储位费合并到ScheduleServer::TYPE_COMMODITY_STORAGE
            //ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH => BTaskAdminBulkPutCommodityBatchCharge::TYPE,
        ];
    }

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
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $this->scheduleSymbol = $this->option('symbol');
        //Helper::WriteLog('charge_schedule', __CLASS__.' >>>>> '.$this->scheduleSymbol);
        $lockCheckTypes = static::lockCheckTypes();

        $mapChargeables = [];
        $mapSchedulesMaked = [];
        foreach ($lockCheckTypes as $_lockType => $_scheTypes) {
            foreach ($_scheTypes as $_sType) {
                $mapChargeables[$_sType] = ['count' => '?'];
                $mapSchedulesMaked[$_sType] = ['count' => '?'];
            }
        }

        //遍历应该生成的schedule，如果发现生成的数目已经够了，并且大锁关联的类型都是这样的情况，那么就提前解锁大锁。
        foreach ($lockCheckTypes as $_lockType => $_scheTypes) {
            $unLockNotifiedKey = self::unLockNotifiedKey($_lockType);
            if (!SimpleRoughLock::isLockExists($_lockType)) {
                //如果当天还没有报告过该类的锁解锁事件，那么就还是要报告一次；否则，就continue。
                if (Redis::get($unLockNotifiedKey)) {
                    continue;
                }
            }
            $typesCanDeleteCount = 0;
            $typesTotalCount = count($_scheTypes);
            foreach ($_scheTypes as $_sType) {
                $chargeablesCount = ScheduleDealer::getAllChargeablesCount($_sType, $this->scheduleSymbol, 999999999);
                $mapChargeables[$_sType]['count'] = $chargeablesCount;

                $schedulesMakedCount = ScheduleServer::getSchedulesCount($_sType, $this->scheduleSymbol);
                $mapSchedulesMaked[$_sType]['count'] = $schedulesMakedCount;

                $bTaskType = self::scheduleTypeMapBTaskType();
                $activeStatusList = BackendTask::activeStatusList();
                // 查看当天未结束的锁库存任务，更新已完成数量，状态
                $bTask = BackendTask::query()->where('created_at', '>', Carbon::today())
                    ->whereIn('status', $activeStatusList)
                    ->where('type', $bTaskType[$_sType])
                    ->first();
                if (!empty($bTask)) {
                    $bTask->progress_current = $schedulesMakedCount;
                    $bTask->succeed_num = $schedulesMakedCount;
                    $bTask->status = BackendTask::STATUS_PROCESSING;
                    if ($schedulesMakedCount >= $chargeablesCount) {
                        $bTask->status = BackendTask::STATUS_ENDED;
                    }
                    $bTask->save();
                }

                Helper::WriteLog('charge_schedule', __CLASS__ . ' type check count:' . $chargeablesCount . ' | ' . $schedulesMakedCount);
                if ($schedulesMakedCount >= $chargeablesCount) {
                    $typesCanDeleteCount++;
                }
            }
            if ($typesCanDeleteCount >= $typesTotalCount) {
                SimpleRoughLock::delete($_lockType);

                Helper::WriteLog('charge_schedule', __CLASS__ . ' good delete lock:' . $_lockType);
                $notifyMsg = $_lockType . " 该类大锁成功解锁。\n" . $this->makeSituationMsg($_scheTypes, $mapChargeables, $mapSchedulesMaked);
                ChargeScheduleNotify::sendInfo($notifyMsg, [Feishu::TAG_CHARGE], Feishu::LEVEL_INFO);

                $this->setUnlockNotified($_lockType, $lockCheckTypes);
            }
        }

        //拿出大锁看一看，如果离expiration还有几分钟，那么就解锁、并且报警通知。（前提是大锁要上得时间比预想的更久一点）
        foreach ($lockCheckTypes as $_dlcType => $_scheTypes) {
            $lockTtl = SimpleRoughLock::getLockTTL($_dlcType);
            if ($lockTtl && $lockTtl > 0 && $lockTtl <= (60 * 11)) {
                SimpleRoughLock::delete($_dlcType);

                Helper::WriteLog('charge_schedule', __CLASS__ . ' deadline delete lock:' . $_dlcType);
                $notifyMsg = $_dlcType . " 该类大锁直到最后才解锁。\n" . $this->makeSituationMsg($_scheTypes, $mapChargeables, $mapSchedulesMaked);
                ChargeScheduleNotify::sendError($notifyMsg, [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);

                $this->setUnlockNotified($_dlcType, $lockCheckTypes);
            }
        }
    }


    private function setUnlockNotified($lockType, $lockCheckTypes)
    {
        $key = self::unLockNotifiedKey($lockType);
        Redis::set($key, 1);
        Redis::expire($key, 3600 * 3 + 1000);

        //{{{ 当全部都完成解锁后，延迟N分钟去进行扣费结果的检查和报告
        $unlockCount = 0;
        foreach ($lockCheckTypes as $_lType => $v) {
            $_key = self::unLockNotifiedKey($_lType);
            if (Redis::get($_key)) {
                $unlockCount++;
            }
        }
        if ($unlockCount >= count($lockCheckTypes)) {
            \Artisan::queue("manuals:charge:check-charge-results  --symbol='" . $this->scheduleSymbol . "'")
                ->delay(300);
        }
        //}}}
    }

    private function makeSituationMsg($scheTypes, $mapChargeables, $mapSchedulesMaked)
    {
        $msg = '';
        foreach ($scheTypes as $sType) {
            $msg .= "\n " . $sType . ' 的可扣费对象数为:' . $mapChargeables[$sType]['count'];
            $msg .= '；已生成计划数为:' . $mapSchedulesMaked[$sType]['count'];

            /*$planTotal = ChargeSchedules::allPlanPriceTotal($sType, $this->scheduleSymbol);
            $chargedTotal = ChargeSchedules::allChargedPriceTotal($sType, $this->scheduleSymbol);
            $msg .= "\n ".' 计划扣费总额为:'.$planTotal;
            $msg .= '；实际扣费总额为:'.$chargedTotal;*/
        }
        return $msg;
    }
}
