<?php

namespace App\Console\Commands\Charge;

use App\Helper;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Lock\SimpleRoughLock;
use Illuminate\Console\Command;

class CheckSchedulesMakingSituation extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'charge:check-schedules-making-situation {--symbol=""}';

    //sample: php artisan charge:check-schedules-making-situation  --symbol='2022-03-22'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查扣费计划队列情况、解锁等。';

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
        $scheduleSymbol = $this->option('symbol');
        $lockCheckTypes = [
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING => [
                ScheduleServer::TYPE_COMMODITY_STORAGE
            ],
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING => [
                ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY,
                ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY,
                ScheduleServer::TYPE_BULK_STORAGE_BOX_ITEM,
            ],
        ];

        //遍历应该生成的schedule，如果发现生成的数目已经够了，并且大锁关联的类型都是这样的情况，那么就提前解锁大锁。
        foreach ($lockCheckTypes as $_lockType => $_scheTypes) {
            if (!SimpleRoughLock::isLockExists($_lockType)) {
                continue; //没锁就不管了，因为数据已经发生变动了。
            }
            $typesCanDeleteCount = 0;
            $typesTotalCount = count($_scheTypes);
            foreach ($_scheTypes as $_sType) {
                $chargeManagerClass = ScheduleServer::getChargeManagerClass($_sType);
                $chargeablesCount = $chargeManagerClass::getAllChargeables()->count(); //TODO 看一下执行的sql语句是啥，只有count才行。
                $schedulesMakedCount = ScheduleServer::getSchedulesCount($_sType, $scheduleSymbol);
                Helper::WriteLog('charge_schedule', __CLASS__.' type check count:'.$chargeablesCount.' | '.$schedulesMakedCount);
                if ($schedulesMakedCount >= $chargeablesCount) {
                    $typesCanDeleteCount ++;
                }
            }
            if ($typesCanDeleteCount >= $typesTotalCount) {
                SimpleRoughLock::delete($_lockType);
                Helper::WriteLog('charge_schedule', __CLASS__.' good delete lock:'.$_lockType);
            }
        }

        //拿出大锁看一看，如果离expiration还有几分钟，那么就解锁、并且报警通知。（前提是大锁要上得时间比预想的更久一点）
        foreach($lockCheckTypes as $_dlcType => $_v) {
            $lockTtl = SimpleRoughLock::getLockTTL($_dlcType);
            if ($lockTtl && $lockTtl>0 && $lockTtl<=(60*15)) {
                SimpleRoughLock::delete($_dlcType);
                Helper::WriteLog('charge_schedule', __CLASS__.' deadline delete lock:'.$_dlcType);
                //TODO 报警通知（包括已完成多少和未完成多少）
            }
        }
    }
 }
