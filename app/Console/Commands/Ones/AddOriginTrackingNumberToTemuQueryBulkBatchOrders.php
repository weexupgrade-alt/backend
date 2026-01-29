<?php

namespace App\Console\Commands\Ones;

use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class AddOriginTrackingNumberToTemuQueryBulkBatchOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:add-origin-tracking-number-to-temu-query-bulk-batch-orders
                           {--type= : deal 处理, rollback 回滚, check 检查}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给批量订单添加原始追踪号';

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
     * @return void
     */
    public function handle(): void
    {
        $type = $this->option('type');
        if ($type === 'deal') {
            $this->deal();
        } elseif ($type === 'rollback') {
            $this->rollback();
        } elseif ($type === 'check') {
            $this->check();
        } else {
            $this->error('请指定操作类型');
        }
    }

    private function deal(): void
    {
        $this->info('开始处理');
        $totalOrders = TemuQueryCustomerLabelBatchOrder::withTrashed()->count();
        $bar = $this->output->createProgressBar($totalOrders);
        $bar->start();
        TemuQueryCustomerLabelBatchOrder::withTrashed()->chunk(100, function ($orders) use ($bar) {
            foreach ($orders as $order) {
                $order->origin_tracking_number = $order->tracking_number;
                $order->save();
                $bar->advance();
            }
        });
        $bar->finish();
        $this->info(PHP_EOL . '处理完成');
    }

    private function rollback(): void
    {
        $this->info('开始回滚');
        $totalOrders = TemuQueryCustomerLabelBatchOrder::withTrashed()->count();
        $bar = $this->output->createProgressBar($totalOrders);
        $bar->start();
        TemuQueryCustomerLabelBatchOrder::withTrashed()->chunk(100, function ($orders) use ($bar) {
            foreach ($orders as $order) {
                $order->origin_tracking_number = null;
                $order->save();
                $bar->advance();
            }
        });
        $bar->finish();
        $this->info(PHP_EOL . '回滚完成');
    }

    private function check(): void
    {
        // 分组一条一条检查
        $this->info('开始检查');
        $totalOrders = TemuQueryCustomerLabelBatchOrder::withTrashed()->count();
        $bar = $this->output->createProgressBar($totalOrders);
        $bar->start();
        $errors = [];
        TemuQueryCustomerLabelBatchOrder::withTrashed()->chunk(100, function ($orders) use ($bar, &$errors) {
            foreach ($orders as $order) {
                if ($order->origin_tracking_number !== $order->tracking_number) {
                    $originTrackingNumber = $order->origin_tracking_number ?? 'null';
                    $errors[] = "原始追踪号: {$originTrackingNumber}, 与追踪号: {$order->tracking_number}不一致";
                }
                $bar->advance();
            }
        });
        $bar->finish();
        if (empty($errors)) {
            $this->info(PHP_EOL . '检查通过');
        } else {
            $this->error(PHP_EOL . '检查失败');
            foreach ($errors as $error) {
                $this->error($error);
            }
        }
    }
}

// @codingStandardsIgnoreEnd
