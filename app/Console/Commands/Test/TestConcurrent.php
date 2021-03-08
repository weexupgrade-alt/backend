<?php

namespace App\Console\Test\Commands;

use Illuminate\Console\Command;
use EasyWeChat;

class TestConcurrent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:concurrent {version}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '';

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
     * @return int
     */
    public function handle()
    {
        $version = $this->argument('version');

        if ($version == 'v1') {
            $this->info('execute v1 function without db lock');
            $this->v1();
        } elseif ($version == 'v2') {
            $this->info('execute v2 function with db lock');
            $this->v2();
        }
    }

    public function v2()
    {
        $max = 10;
        for ($i = 0; $i < $max; $i++) {
            $pid = pcntl_fork();
            if ($pid == 0) {
                $time = time();
                $user = \App\User::find(81001);
                $user->deduceBalance(1, 'v2 balance deduce with db lock' . $time);
                exit();
            }
        }
    }

    public function v1()
    {
        $max = 10;
        for ($i = 0; $i < $max; $i++) {
            $pid = pcntl_fork();
            if ($pid == 0) {
                $time = time();
                $user = \App\User::find(81001);
                $user->deduceBalanceV1(1, 'v1 balance deduce without db lock' . $time);
                exit();
            }
        }
    }
}
