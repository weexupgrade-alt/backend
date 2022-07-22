<?php

namespace App\Console\Commands\User;

use App\Helper;
use App\Mail\UserRegister;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendVerifyEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:SendVerifyEmail  {--id=""}';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给用户发验证邮箱邮件。';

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
        $userId = $this->option('id');
        $user = User::findOrFail($userId);
        $user->sendEmailVerification();
    }
 }
