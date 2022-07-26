<?php

namespace App\Console\Commands\User;

use App\Helper;
use App\Mail\UserRegister;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class CreateEmailTokenForNull extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:CreateEmailTokenForNull';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给用户补充emailToken。';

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
        $users = User::query()
            ->whereNull('email_verify_token')
            ->get();
        $count = 0;
        foreach ($users as $user) {
            if ($user->email_verify_token) continue;
            $this->comment($user->id);
            $count++;
            $user->email_verify_token = md5(uniqid());
            $user->save();
        }
        $this->comment($count);
    }
 }
