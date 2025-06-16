<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class BatchUpdateWrongSignatureFeeOrders extends Command
{
    private const WRONG_SIGNATURE = '{"service": "SIGCON"}';
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'one:BatchUpdateWrongSignatureFeeOrders {--confirm=0}';
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '批量修改错误签名费订单';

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
        $confirm = $this->option('confirm') === '1';
        $count = 0;
        DB::transaction(function () use ($confirm, &$count) {
            OutboundOrder::query()->whereIn('orderId', [//60条记录
                'O8306525061600009',
                'O8306525061600012',
                'O8306525061600016',
                'O8306525061600017',
                'O8306525061600018',
                'O8306525061600019',
                'O8306525061600020',
                'O8306525061600021',
                'O8306525061600022',
                'O8306525061600023',
                'O8306525061600024',
                'O8306525061600025',
                'O8306525061600026',
                'O8306525061600028',
                'O8306525061600029',
                'O8306525061600031',
                'O8306525061600032',
                'O8306525061600033',
                'O8306525061600035',
                'O8306525061600036',
                'O8306525061600037',
                'O8306525061600038',
                'O8306525061600039',
                'O8306525061600040',
                'O8306525061600041',
                'O8306525061600043',
                'O8306525061600044',
                'O8306525061600045',
                'O8306525061600046',
                'O8306525061600047',
                'O8306525061600048',
                'O8306525061600050',
                'O8306525061600051',
                'O8306525061600053',
                'O8306525061600055',
                'O8306525061600056',
                'O8306525061600057',
                'O8306525061600059',
                'O8306525061600061',
                'O8306525061600062',
                'O8306525061600063',
                'O8306525061600064',
                'O8306525061600065',
                'O8306525061600066',
                'O8306525061600067',
                'O8306525061600068',
                'O8306525061600069',
                'O8306525061600070',
                'O8306525061600071',
                'O8306525061600072',
                'O8306525061600073',
                'O8306525061600074',
                'O8306525061600075',
                'O8306525061600076',
                'O8313225061600001',
                'O8313225061600002',
                'O8313225061600003',
                'O8313225061600004',
                'O8334025061600005',
                'O8358925061600074',
            ])
                ->whereIn('state', [
                    OutboundOrder::STATE_DRAFT,
                    OutboundOrder::STATE_WAITING_FOR_SORT
                ])
                ->where('shipping_channel_meta', '=', self::WRONG_SIGNATURE)
                ->where('created_at', '>', '2025-06-15 19:35:00')
                ->chunkById(1000, function ($orders) use ($confirm, &$count) {
                    foreach ($orders as $order) {
                        $order->shipping_channel_meta = ['service' => 'DELCON'];
                        $count++;
                        $this->line('修改成功' . $order->orderId);
                        if ($confirm) {
                            Helper::writeLog('debug', '批量修改错误签名费订单' . $order->orderId . '修正签名费-字段：shipping_channel_meta 由「{"service": "SIGCON"}」改为「{"service": "DELCON"})');
                            $order->save();
                        }
                    }
                });
        });
        $s = [82570,83591,83140,83065,82914,83589,84278,83340,83132,83227,83346];
        $this->line('修改签名完成，共修改' . $count . '个出库单');
        return 0;
    }
}
// @codingStandardsIgnoreEnd
