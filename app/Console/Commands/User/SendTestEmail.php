<?php

namespace App\Console\Commands\User;

use App\Helper;
use App\Mail\AttatchmentTest;
use App\Mail\UserRegister;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendTestEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:SendTestEmail ';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '。';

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
        $email = 'huangning6163@163.com';

        Mail::to($email)->send(new AttatchmentTest());
    }
 }
