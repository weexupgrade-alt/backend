<?php

namespace App\Console\Commands\Ones;

use Illuminate\Console\Command;
use App\Helper;
use App\Models\OrderLogistics;

class ChangeOrderLogisticsChannelKey extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:change-order-logistics-shipping-channel-key';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新订单物流信息渠道 key';

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        ini_set('memory_limit', '4G');

        try {
            // 处理订单物流信息
            $this->info('处理订单物流信息');
            Helper::WriteLog('change_shipping_channel_key_to_new', '处理订单物流信息');
            self::updateOrderLogistics('DHL_EC_Expedited', 'DHL_EC_EXP');
            self::updateOrderLogistics('DHL_EC_Expedited_Max', 'DHL_EC_MAX');
            self::updateOrderLogistics('DHL_EC_Expedited_PLUS', 'DHL_EC_EXP_PLUS');
            self::updateOrderLogistics('UPS_Grd', 'UPS_GRD');
            self::updateOrderLogistics('FedEx', 'FedEx_GRD');
            self::updateOrderLogistics('UPS_2nd', 'UPS_2_DAY_AIR');

            self::updateOrderLogistics('DHL_EC_Expedited', 'DHL_EC_EXP', true);
            self::updateOrderLogistics('DHL_EC_Expedited_Max', 'DHL_EC_MAX', true);
            self::updateOrderLogistics('DHL_EC_Expedited_PLUS', 'DHL_EC_EXP_PLUS', true);
            self::updateOrderLogistics('UPS_Grd', 'UPS_GRD', true);
            self::updateOrderLogistics('FedEx', 'FedEx_GRD', true);
            self::updateOrderLogistics('UPS_2nd', 'UPS_2_DAY_AIR', true);
            $this->info('订单物流信息处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '订单物流信息处理完成');

        } catch (\Throwable $th) {
            Helper::WriteLog('change_shipping_channel_key_to_new', '更新失败-'.$th->getMessage());
            throw $th;
        }
    }

    public function updateOrderLogistics($old, $new, $finished = false)
    {
        if ($finished) {
            Helper::WriteLog('change_shipping_channel_key_to_new', '订单物流信息-其他-从 '.$old.' 更新为 '.$new);
            $this->info('订单物流信息-其他-从 '.$old.' 更新为 '.$new);

            OrderLogistics::query()
                ->where('channel_key', $old)
                ->orderByDesc('id')
                ->chunk(500, function ($items) use ($new)
                {
                    foreach ($items as $item) {
                        $item->update([
                            'channel_key' => $new
                        ]);
                    }
                });
        } else { // 未完成
            Helper::WriteLog('change_shipping_channel_key_to_new', '订单物流信息-未完成-从 '.$old.' 更新为 '.$new);
            $this->info('订单物流信息-未完成-从 '.$old.' 更新为 '.$new);

            OrderLogistics::query()
                ->where('channel_key', $old)
                ->whereNotIn('status', ['送达', '已接受'])
                ->orderByDesc('id')
                ->chunk(500, function ($items) use ($new)
                {
                    foreach ($items as $item) {
                        $item->update([
                            'channel_key' => $new
                        ]);
                    }
                });
        }
    }
}
