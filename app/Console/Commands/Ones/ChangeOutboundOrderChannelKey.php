<?php

namespace App\Console\Commands\Ones;

use Illuminate\Console\Command;
use App\Helper;
use App\OutboundOrder;

class ChangeOutboundOrderChannelKey extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:change-outbound-order-channel-key';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新小包出库单渠道 key';

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        ini_set('memory_limit', '4G');

        try {
            // 处理小包订单
            $this->info('处理小包订单');
            Helper::WriteLog('change_shipping_channel_key_to_new', '处理小包订单');
            self::updateOutboundOrder('DHL_EC_Expedited', 'DHL_EC_EXP');
            self::updateOutboundOrder('DHL_EC_Expedited_Max', 'DHL_EC_MAX');
            self::updateOutboundOrder('DHL_EC_Expedited_PLUS', 'DHL_EC_EXP_PLUS');
            self::updateOutboundOrder('UPS_Grd', 'UPS_GRD');
            self::updateOutboundOrder('FedEx', 'FedEx_GRD');
            self::updateOutboundOrder('ZIPTO_LTL_DELIVERY', 'ZIPTO_HD_LTL');
            self::updateOutboundOrder('UPS_2nd', 'UPS_2_DAY_AIR');

            self::updateOutboundOrder('DHL_EC_Expedited', 'DHL_EC_EXP', true);
            self::updateOutboundOrder('DHL_EC_Expedited_Max', 'DHL_EC_MAX', true);
            self::updateOutboundOrder('DHL_EC_Expedited_PLUS', 'DHL_EC_EXP_PLUS', true);
            self::updateOutboundOrder('UPS_Grd', 'UPS_GRD', true);
            self::updateOutboundOrder('FedEx', 'FedEx_GRD', true);
            self::updateOutboundOrder('ZIPTO_LTL_DELIVERY', 'ZIPTO_HD_LTL', true);
            self::updateOutboundOrder('UPS_2nd', 'UPS_2_DAY_AIR', true);
            $this->info('小包订单处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '小包订单处理完成');

        } catch (\Throwable $th) {
            Helper::WriteLog('change_shipping_channel_key_to_new', '更新失败-'.$th->getMessage());
            throw $th;
        }
    }

    public function updateOutboundOrder($old, $new, $finished = false)
    {
        if ($finished) { // 其他
            Helper::WriteLog('change_shipping_channel_key_to_new', '小包订单-其他-从 '.$old.' 更新为 '.$new);
            $this->info('小包订单-其他-从 '.$old.' 更新为 '.$new);
            OutboundOrder::query()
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
            Helper::WriteLog('change_shipping_channel_key_to_new', '小包订单-未完成-从 '.$old.' 更新为 '.$new);
            $this->info('小包订单-未完成-从 '.$old.' 更新为 '.$new);
            OutboundOrder::query()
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
