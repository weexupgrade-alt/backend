<?php

namespace App\Console\Commands\UserPanel;

use App\Services\UserPanel\UserPanelService;
use Illuminate\Console\Command;
use App\ChargeDetail;

class SyncChargeDetails extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user-panel:sync-chargedetails';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步用户到 UserPanel 服务';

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
     *
     * @return mixed
     */
    public function handle()
    {
        $details = ChargeDetail::all();
        $service = new UserPanelService();
        foreach ($details as $detail) {
            $service->createChargeDetail($detail);
        }
    }
}
