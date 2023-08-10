<?php

namespace App\Console\Commands\Sys\Sync;

use App\User;
use App\Warehouse;
use Illuminate\Console\Command;

class SyncUserState extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:sync:user-states';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从用户面板同步用户当前状态';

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
        $panel = app("user_panel");
        // 此处只是从用户面板同步用户状态， 不用关心币种
        // 传入个默认币种通过检测
        $users = $panel->getUsers(null, null, Warehouse::CURRENCY_USD);

        foreach ($users as $user) {
            $info = "[" . date('Y-m-d H:i:s') . "] " . $user['id'] . ', ' . $user['status'];
            $result = User::overwriteState($user['id'], $user['status']);

            if ($result === false) {
                $info .= ' - skipped';
            } else {
                $info .= ' - updated';
            }

            $this->info($info);
        }
    }
}
