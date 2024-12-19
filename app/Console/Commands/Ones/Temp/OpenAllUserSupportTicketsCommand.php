<?php

namespace App\Console\Commands\Ones\Temp;

use App\User;
use Illuminate\Console\Command;

class OpenAllUserSupportTicketsCommand extends Command
{
    protected $signature = 'ones:temp:open-all-user-support-tickets';

    protected $description = '打开所有用户的 开通工单的功能';

    public function handle()
    {
        \DB::transaction(function ()  {
            User::query()
                ->where('support_tickets', false)
                ->get()
                ->each(function ($user) {
                    $user->support_tickets = true;
                    $user->save();

                    $this->info("{$user->id}  开通工单功能已经打开");
                });
        });
    }
}
