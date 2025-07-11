<?php

namespace App\Console\Commands\Manuals\Charge;

use App\Services\Business\Charge\Schedule\ScheduleServer;
use Illuminate\Console\Command;

class ScheduleDoCharge extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:charge:schedule-do-Charge  {--type=""} {--typeId=""} {--symbol=""}';

    //sample: php artisan manuals:charge:schedule-do-Charge --type='bulk_put_commodity_batch' --typeId=xxx --symbol='2022-05-20'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从一个扣费计划执行扣费。';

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
        $type = $this->option('type');
        $typeId = $this->option('typeId');
        $scheduleSymbol = $this->option('symbol');

        $chargeableClass = ScheduleServer::getChargeableClass($type);
        $chargeable = $chargeableClass::findOrFail($typeId);
        ScheduleServer::makeFromExistedSchedule($type, $chargeable, $scheduleSymbol)->doCharge();
    }
}
