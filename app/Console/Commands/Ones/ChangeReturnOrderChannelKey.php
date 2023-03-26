<?php

namespace App\Console\Commands\Ones;

use Illuminate\Console\Command;
use App\Helper;
use App\ReturnOrder;

class ChangeReturnOrderChannelKey extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:change-return-order-shipping-channel-key';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新退件单渠道 key';

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        ini_set('memory_limit', '4G');

        try {
            // 处理退件订单
            $this->info('处理退件单');
            Helper::WriteLog('change_shipping_channel_key_to_new', '处理退件单');
            self::updateReturnOrder('UPS_Grd', 'UPS_GRD');
            self::updateReturnOrder('UPS_Grd', 'UPS_GRD', true);
            $this->info('退件订单处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '退件订单处理完成');

        } catch (\Throwable $th) {
            Helper::WriteLog('change_shipping_channel_key_to_new', '更新失败-'.$th->getMessage());
            throw $th;
        }
    }

    public function updateReturnOrder($old, $new, $finished = false)
    {

        if ($finished) { // 其他
            Helper::WriteLog('change_shipping_channel_key_to_new', '退件单-其他-从 '.$old.' 更新为 '.$new);
            $this->info('退件单-其他-从 '.$old.' 更新为 '.$new);

            ReturnOrder::query()
                ->withTrashed()
                ->where('shipping_channel_key', $old)
                ->orderByDesc('id')
                ->chunk(500, function ($items) use ($new)
                {
                    foreach ($items as $item) {
                        $item->update([
                            'shipping_channel_key' => $new
                        ]);
                    }
                });
        } else { // 未完成
            Helper::WriteLog('change_shipping_channel_key_to_new', '退件单-未完成-从 '.$old.' 更新为 '.$new);
            $this->info('退件单-未完成-从 '.$old.' 更新为 '.$new);

            ReturnOrder::query()
                ->where('shipping_channel_key', $old)
                ->where('state', '<>', 'finished')
                ->orderByDesc('id')
                ->chunk(500, function ($items) use ($new)
                {
                    foreach ($items as $item) {
                        $item->update([
                            'shipping_channel_key' => $new
                        ]);
                    }
                });
        }
    }
}
