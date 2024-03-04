<?php

namespace App\Console\Commands\Ones;

use App\Models\WarehouseBindChannel;
use App\OutboundOrder;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class DhlInternationalInitializeCommand extends Command
{
    protected $signature = 'dhl:international-initialize {--step=0}';

    protected $description = 'dhl 国际渠道初始化脚本，运行一次后可以删除';

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('delete-old-dhl-international-order', $message);
    }

    public function handle(): void
    {
        $this->option('step') === '1' && $this->initializeWarehouse();
        $this->option('step') === '2' && $this->deleteOldDhlInternationalOrder();
    }


    /**
     * 给 IL1 初始化渠道
     */
    public function initializeWarehouse()
    {
        $channels = [
            'DHL_PACKET_INT_PKY',
            'DHL_PARCEL_INT_STANDARD_PLY',
            'DHL_PARCEL_INT_DIRECT_PLT',
        ];
        $warehouseId = 1;
        foreach ($channels as $channel) {
            $bindChannel = new WarehouseBindChannel();
            $bindChannel->warehouse_id = $warehouseId;
            $bindChannel->channel_key = $channel;
            $bindChannel->save();
        }
    }

    /**
     * 删除未完成的 旧的 dhl 国际订单
     */
    public function deleteOldDhlInternationalOrder()
    {
        $orders = OutboundOrder::whereIn('shipping_channel_key', [
            'DHL_GM_PACKET_PLUS', 'DHL_GM_Parcel_Priority', 'DHL_GM_Packet_Priority'
        ])->where('state', '!=', 'finished')->get();
        $this->infoAndLog('删除未完成的 dhl 旧国际订单' . $orders->count() . '条');
        \DB::transaction(function () use ($orders) {
            $orders->each(function ($order) {
                OutboundOrder::withoutEvents(function () use ($order) {
                    $this->infoAndLog('删除订单' . $order->id);
                    $order->delete();
                });
            });
        });
        $this->infoAndLog('删除完成');
    }
}
