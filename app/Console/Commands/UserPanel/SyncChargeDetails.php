<?php

namespace App\Console\Commands\UserPanel;

use App\Services\UserPanel\UserPanelService;
use Illuminate\Console\Command;
use App\User;
use App\Helper;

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
        $users = User::where('balance', '<', 0)->get();
        $service = app('user_panel');

        foreach ($users as $user) {
            $name = 'USER_TRANSFER';
            $mode = 'once';
            $warehouseId = 0;
            $userId = $user->id;
            $identifier = "{$user->id}";
            $identifierType = 'UserTransfer';
            $amount = abs($user->balance);
            $requestUUID = Helper::createUuid();
            $direction = 'out';

            $service->pushInvoice(
                $name,
                $mode,
                $warehouseId,
                $userId,
                $identifier,
                $identifierType,
                $amount,
                $requestUUID,
                $direction
            );
        }
    }
}
