<?php

namespace App\Console\Commands\Manuals;

use App\AdminUser;
use App\Helper;
use App\Mail\UserRegister;
use App\Mail\UserStrongPwd;
use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class InitForStrongPw extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'init:forStrongPw';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'init:forStrongPw';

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
     * @return void
     * @throws
     */
    public function handle()
    {
        AdminUser::query()->update(['password_verify' => 1]);
    }
 }
