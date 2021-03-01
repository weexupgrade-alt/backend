<?php

namespace App\Console\Commands;

use App\User;
use App\UserStatement;
use App\UserStatementRecord;
use App\ReconcileLog;
use Illuminate\Console\Command;

class SystemReconcile extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'system-reconclie';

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
        $this->checkUserStatement();
        $this->checkUserBalance();
    }

    public function checkUserStatement()
    {
        User::chunk(300, function ($users) {
            foreach ($users as $user) {
                $statments = UserStatement::where('user_id', $user->id)
                    //TODO limit range
                    ->orderBy('created_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->select(['id', 'beforeAmount', 'afterAmount', 'in', 'out'])
                    ->get();

                $lastStatment = null;
                foreach ($statments as $statment) {
                    if ($lastStatment) {
                        //检查当前记录的初始值和上一条记录的最终值是否相符
                        if ($statment->beforeAmount != $lastStatment->afterAmount) {
                            ReconcileLog::record($statment, '余额流水异常');
                            $this->error('find error ' . $statment->id);
                        }
                    }
                    $lastStatment = $statment;
                }
            }
        });
    }

    public function checkUserBalance()
    {
        User::chunk(300, function ($users) {
            foreach ($users as $user) {
                $lastStatment = UserStatement::getLastByUser($user->id);
                if ($lastStatment && $user->balance != $lastStatment->afterAmount) {
                    ReconcileLog::record($user, '余额不匹配');
                    $this->error('用户余额不匹配');
                }
            }
        });
    }

    public function checkChargeDetai()
    {
    }
}
