<?php

namespace App\Console\Commands\Test;

use Illuminate\Console\Command;
use App\User;
use App\UserBill;

class TestPayBills extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:pay-bill {version}';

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
        $this->resetBalance();
        $this->createBills(10);

        if ($version == 'v1') {
            $this->info('execute v1 pay user bill without db lock');
            $this->v1();
        } elseif ($version == 'v2') {
            $this->info('execute v2 pay user bill with db lock!');
            $this->v2();
        }
    }

    public function getUser()
    {
        //每次使用都从数据库查询
        return User::find(81001);
    }

    public function createBills($bill_count = 300)
    {
        $user = $this->getUser();
        $bills = array_fill(0, $bill_count, [
            'user_id' => $user->id,
            'order_id' => 0,
            'remark' => 'for pay bill test',
            'amount' => 1,
        ]);
        try {
            UserBill::insert($bills);
            $this->info("created {$bill_count} bills for user {$user->id}, wait 3 seconds");
            sleep(3);
        } catch (\Exception $e) {
            dd('create bills fail:' . $e->getMessage());
        }
    }

    public function resetBalance()
    {
        //重置 credit 和 balance
        $user = $this->getUser();
        $user->credit = 100;
        $user->save();
        $user->addBalance(-$this->getUser()->balance, 'reset balanace');

        $this->info("reset credit & balance for user {$user->id}");
        $this->info("creditPlusAmount for user: {$this->getUser()->creditPlusAmount()}");
    }

    public function v1()
    {
        $this->getUser()->addBalanceV1(1000, 'add balance for bill v1');
    }

    public function v2()
    {
        $this->getUser()->addBalance(1000, 'add balance for bill v2');
    }
}
