<?php

namespace App\Console\Commands\UserPanel;

use Illuminate\Console\Command;
use App\User;
use Carbon\Carbon;

class InitUserPanelData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user-panel:init-data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步并初始化数据到 UserPanel 服务';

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
            $service->pushUser($user);

            if ($user->balance < 0) {
                $name = 'USER_TRANSFER';
                $mode = 'once';
                $warehouseId = 0;
                $amount = abs($user->balance);

                $service->request("User Transfer", "POST", "/users/{$user->id}/pay", [
                    "json" => [
                        "details" => [
                            "name" => $name,
                            "plan_amount" => $amount,
                            "charged_at" => Carbon::now("UTC"),
                            "identifier_type" => "{$user->id}",
                            "identifier" => "UserTransfer",
                            "mode" => $mode,
                        ],
                        "warehouse_id" => $warehouseId,
                        "amount" => $amount,
                        "remark" => "{$name} {$user->id}",
                        "force_cost" => true
                    ],
                ]);
            }
        }
    }
}
