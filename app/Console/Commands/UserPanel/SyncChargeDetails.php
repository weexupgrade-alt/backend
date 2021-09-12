<?php

namespace App\Console\Commands\UserPanel;

use App\Services\UserPanel\UserPanelService;
use Illuminate\Console\Command;
use App\User;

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
        $users = User::all();
        $service = app('user_panel');

        foreach ($users as $user) {
            $balance = $user->balance;

            if ($balance < 0) {
                $name = 'USER_TRANSFER';
                $mode = 'once';
                $warehouseId = 0;
                $userId = $user->id;
                $identifier = $user->id;
                $identifierType = 'UserTransfer';
                $amount = abs($balance);
                $direction = 'out';

                $service->pushInvoice($name, $mode, $warehouseId, $userId, $identifier, $identifierType, $amount, $direction);
            }
        }
    }
}
