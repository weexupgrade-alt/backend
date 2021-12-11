<?php

namespace App\Console\Commands;

use App\Helper;
use Illuminate\Console\Command;
use Carbon\Carbon;

class SyncUserState extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:user-states';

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
        $users = $panel->getUsers();

        foreach ($users as $user) {
            $this->line("->" . $user['id'] . ', ' . $user['status']);
            \App\User::overwriteState($user['id'], $user['status']);
        }
    }
}
