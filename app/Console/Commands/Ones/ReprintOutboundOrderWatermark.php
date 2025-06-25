<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class ReprintOutboundOrderWatermark extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:ReprintOutboundOrderWatermark {--confirm=0}';
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '指定出库单重新打印水印';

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
        $now = now();
        $confirm = $this->option('confirm') === '1';
        $count = 0;
        DB::transaction(function () use ($confirm, &$count) {
            OutboundOrder::query()->whereIn('orderId', [
                'O8306525061600009',
                'O8306525061600012',
                'O8313225061600001',
                'O8313225061600002',
                'O8313225061600003',
                'O8313225061600004',
                'O8334025061600005',
                'O8358925061600074'
            ])
                ->whereIn('state', [
                    OutboundOrder::STATE_WAITING_FOR_SORT
                ])
                ->where('created_at', '>', '2025-06-15 19:35:00')
                ->chunkById(1000, function ($orders) use ($confirm, &$count) {
                    foreach ($orders as $order) {
                        $order->beforeConfirm();
                        $order->labelImageWatermarkByKafka();
                        $count++;
                        $this->line('修改成功' . $order->orderId);
                        if ($confirm) {
                            Helper::writeLog('debug', '重新获取打水印订单' . $order->orderId);
                            $order->save();
                        }
                    }
                });
        });
        $noUpdate = OutboundOrder::query()->whereIn('orderId', [//60条记录
             'O8306525061600009',
             'O8306525061600012',
             'O8313225061600001',
             'O8313225061600002',
             'O8313225061600003',
             'O8313225061600004',
             'O8334025061600005',
             'O8358925061600074'
        ])->where('confirm_at',  '<=', $now->toDateString())->pluck('orderId');
        $this->line('待修改的订单有' . $noUpdate->count() . '个');
        $this->line('已完成' . $count . '个出库单');
        return 0;
    }
}
// @codingStandardsIgnoreEnd
