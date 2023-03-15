<?php

namespace App\Console\Commands\Manuals\Init;

use App\AdminUser;
use Illuminate\Console\Command;

class InitForStrongPw extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:init:forStrongPw';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '初始化管理员 password_verify 为 1';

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
