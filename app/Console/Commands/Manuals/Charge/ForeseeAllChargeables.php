<?php

namespace App\Console\Commands\Manuals\Charge;

use App\Services\Business\Charge\Schedule\ScheduleServer;
use Illuminate\Console\Command;

class ForeseeAllChargeables extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:charge:foresee-all-chargeables  {--type=""}';

    //sample: php artisan manuals:charge:foresee-all-chargeables --type='commodity_storage'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'ForeseeAllChargeables。';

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
        $this->comment('------- ' . $type . ' -------');
        $managerClass = ScheduleServer::getChargeManagerClass($type);
        $records = $managerClass::getAllChargeables();
        $count = 0;
        foreach ($records as $record) {
            $count++;
            print_r($record->toArray());
        }
        $this->comment('------- ' . $type . ' -------' . 'TOTAL COUNT:' . $count);
    }
}
