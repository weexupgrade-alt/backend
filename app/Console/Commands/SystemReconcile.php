<?php

namespace App\Console\Commands;

use App\User;
use App\UserStatement;
use App\UserStatementRecord;
use App\ReconcileLog;
use App\ChargeDetail;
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

    const DAYS = 7;

    protected $start_date = null;
    protected $end_date = null;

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
        $this->start_date = now()->subDays(self::DAYS)->startOfDay();
        $this->end_date = now()->endOfDay();

        $this->checkUserStatement();
        $this->checkUserBalance();
        $this->checkChargeDetai();
        $this->sendNotification();
    }

    public function checkUserStatement()
    {
        User::chunk(300, function ($users) {
            foreach ($users as $user) {
                $statments = UserStatement::where('user_id', $user->id)
                    ->where('created_at', '>=', $this->start_date)
                    ->orderBy('created_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->select(['id', 'beforeAmount', 'afterAmount', 'in', 'out', 'created_at'])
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
                //检查 statment 和 user 表记录是否相符
                $lastStatment = UserStatement::getLastByUser($user->id);
                if ($lastStatment && $user->balance != $lastStatment->afterAmount) {
                    ReconcileLog::record($user, '余额不匹配', 'put');
                    // $this->error('用户余额不匹配');
                }

                //检查区间余额累计
            }
        });
    }

    public function checkChargeDetai()
    {
        $classes = [
            \App\OutboundOrder::class,
            \App\BulkOutboundOrder::class,
            // \App\ReturnPlanEntryError::class,
            \App\ReturnOrder::class,

            // \App\ReturnPlanEntryBox::class,
            // \App\BulkWarehouseEntry::class,
            // \App\ReturnPlanEntry::class,
            // \App\BulkStorageHistory::class,

            // \App\Commodity::class,
            // \App\BulkCommodity::class,
        ];

        foreach ($classes as $class) {
            $this->info('start process ' . $class);
            $query = $class::where('created_at', '>=', $this->start_date)
            ->select(['id', 'user_id', 'created_at']);

            if ($class == \App\OutboundOrder::class) {
                $query->where('state', \App\OutboundOrder::STATE_FINISHED);
            } elseif ($class == \App\ReturnPlanEntryError::class) {
            } elseif ($class == \App\ReturnOrder::class) {
                $query->where('state', \App\ReturnOrder::STATE_FINISHED);
            } elseif ($class == \App\BulkOutboundOrder::class) {
                $query->where('state', \App\BulkOutboundOrder::STATE_FINISHED);
            } elseif ($class == \App\ReturnPlanEntryBox::class) {
                $query->where('state', \App\ReturnPlanEntryBox::STATE_CHECKED);
            } elseif ($class == \App\BulkWarehouseEntry::class) {
            } elseif ($class == \App\ReturnPlanEntry::class) {
                $query->where('state', \App\ReturnPlanEntry::STATE_CHECKED);
            } elseif ($class == \App\BulkStorageHistory::class) {
            }

            $index = 1;
            $rs = $query->chunk(5000, function ($items) use ($class, &$index) {
                $this->info("\nget items:" . ($index - 1) * 5000 . '-' . $index * 5000 . "\n");
                foreach ($items as $item) {
                    $query = ChargeDetail::where('chargeable_type', $class)
                            ->where('chargeable_id', $item->id);
                    if (isset($item->user_id)) {
                        $query->where('user_id', $item->user_id);
                    }

                    $count = $query->count();

                    if ($count == 0) {
                        ReconcileLog::record($item, 'chargeable 记录不存在');
                        // $this->error('记录不存在 ' . $class . ':' . $item->id);
                    }
                }
                $index++;
                unset($items);
            });

            unset($rs);
        }
    }

    public function sendNotification()
    {
        $logs = \App\ReconcileLog::where('created_at', '>=', now()->startOfDay())->get();
        if ($logs->count() > 0) {
            $message = '对账发现异常，请及时处理. ' . date('Y-m-d H:i:s') . "\n"
                . $logs->map(function ($log) {
                    return $log->id . ' | ' . $log->logable_type . ' | ' . $log->logable_id . ' | ' . $log->remark;
                })->join("\n");

            \App\Services\Notify\Feishu::sendNotifyText($message);
        } else {
            $message =
                "---------------------\n"
                . '对账未发现异常. ' . date('Y-m-d H:i:s') . "\n"
                . "---------------------\n";

            \App\Services\Notify\Feishu::sendNotifyText($message);
        }
    }
}
