<?php

namespace App\Console\Commands\Ones;

use App\BulkOutboundOrderDelivery;
use Illuminate\Console\Command;
use App\Helper;
use App\Models\OrderLogistics;
use App\OutboundOrder;
use App\ReturnOrder;

class ChangeShippingChannelKeyToNew extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:change-shipping-channel-key-to-new';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '渠道 key 更新以后，处理历史数据';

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
            $this->info('小包订单处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '小包订单处理完成');

            // 处理大宗订单发货单
            $this->info('处理大宗订单发货单');
            Helper::WriteLog('change_shipping_channel_key_to_new', '处理大宗订单发货单');
            self::updateBulkOutboundOrderDelivery('fedex', 'FedEx_GRD');
            self::updateBulkOutboundOrderDelivery('ups', 'UPS_GRD');
            $this->info('大宗订单发货单处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '大宗订单发货单处理完成');

            // 处理退件订单
            $this->info('处理退件单');
            Helper::WriteLog('change_shipping_channel_key_to_new', '处理退件单');
            self::updateReturnOrder('UPS_Grd', 'UPS_GRD');
            $this->info('退件订单处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '退件订单处理完成');

            // 处理订单物流信息
            $this->info('处理订单物流信息');
            Helper::WriteLog('change_shipping_channel_key_to_new', '处理订单物流信息');
            self::updateOrderLogistics('DHL_EC_Expedited', 'DHL_EC_EXP');
            self::updateOrderLogistics('DHL_EC_Expedited_Max', 'DHL_EC_MAX');
            self::updateOrderLogistics('DHL_EC_Expedited_PLUS', 'DHL_EC_EXP_PLUS');
            self::updateOrderLogistics('UPS_Grd', 'UPS_GRD');
            self::updateOrderLogistics('FedEx', 'FedEx_GRD');
            self::updateOrderLogistics('UPS_2nd', 'UPS_2_DAY_AIR');
            $this->info('订单物流信息处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '订单物流信息处理完成');

        } catch (\Throwable $th) {
            Helper::WriteLog('change_shipping_channel_key_to_new', '更新失败-'.$th->getMessage());
            throw $th;
        }
    }

    public function updateOutboundOrder($old, $new)
    {
        Helper::WriteLog('change_shipping_channel_key_to_new', '小包订单-从 '.$old.' 更新为 '.$new);
        $this->info('小包订单-从 '.$old.' 更新为 '.$new);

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
    }

    public function updateBulkOutboundOrderDelivery($old, $new)
    {
        Helper::WriteLog('change_shipping_channel_key_to_new', '大宗订单发货单-从 '.$old.' 更新为 '.$new);
        $this->info('从 '.$old.' 更新为 '.$new);

        BulkOutboundOrderDelivery::query()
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
    }

    public function updateReturnOrder($old, $new)
    {
        Helper::WriteLog('change_shipping_channel_key_to_new', '退件单-从 '.$old.' 更新为 '.$new);
        $this->info('退件单-从 '.$old.' 更新为 '.$new);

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
    }

    public function updateOrderLogistics($old, $new)
    {
        Helper::WriteLog('change_shipping_channel_key_to_new', '订单物流信息-从 '.$old.' 更新为 '.$new);
        $this->info('订单物流信息-从 '.$old.' 更新为 '.$new);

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
    }
}
