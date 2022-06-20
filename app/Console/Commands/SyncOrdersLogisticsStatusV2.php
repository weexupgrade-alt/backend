<?php

namespace App\Console\Commands;

use AlibabaCloud\Dbs\Dbs;
use App\Helper;
use App\Models\OrderLogistics;
use App\OutboundOrder;
use App\Services\Logistics\LogisticsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncOrdersLogisticsStatusV2 extends Command
{
    protected $signature = 'sync:orders-logistics-status-v2 {--index_crontab=-1}';

    protected $description = '更新物流状态';

    private $companies = [
        'dhl',
        'fedex',
        'osm',
        'ups',
        'asendia',
    ];

    private function getChannelKeys(){
        $channel_keys = [];
        foreach ($this->companies as $company) {
            $config_file = "channel_".$company;
            $shipping_config = config("shipping.".$config_file);
            foreach ($shipping_config as $channel => $tmp){
                $channel_keys[$channel] = $company;
            }
        }
        return $channel_keys;
    }

    public function handle()
    {
        $index_crontab = $this->option('index_crontab');
        if ($index_crontab == -1){
            dd("指定正确的index_crontab");
        }
        $channelKeys = $this->getChannelKeys();
        $today = date('Y-m-d');
        //要读取的订单，应是：channel_keys 在所属的物流公司的 channel 中； 其次是未有送达的订单
        DB::table('outbound_orders')->where('state','finished')->whereRaw("mod(id,20) = $index_crontab")
            ->whereNotNull('tracking_no')
            ->whereIn('shipping_channel_key', array_keys($channelKeys))->where(function ($query) {
            $query->whereNull('delivery_info')->orWhere('delivery_info',"<>","送达");
        })->chunkById(1000,function ($orders) use ($today, $channelKeys) {
            foreach ($orders as $order){
                try {
                    $company = $channelKeys[$order->shipping_channel_key];
                    $result = LogisticsService::getTrackingStatusV2($company, $order->warehouse_id, $order->tracking_no);

                    if (isset($result['status']) && isset($result['status_time'])) {
                        DB::table('outbound_orders')->where('id',$order->id)->update([
                            'delivery_info' => $result['status'],
                            'delivered_time' => $result['status_time'],
                        ]);

                        if (empty($result['status'])){ //有的可能正常响应（dhl），但是状态为空，记录该情况，然后跳过
                            $message = "$today, $company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$result['status']}, {$result['status_time']}";
                            Helper::writeLog("tracking/{$company}_success", $message);
                            continue;
                        }

                        //使用 firstOrCreate 防止重复写入数据
                        OrderLogistics::firstOrCreate([
                            'orderable_id' => $order->id,
                            'orderable_type' => 'App\OutboundOrder',
                            'channel' => $company,
                            'channel_key' => $order->shipping_channel_key,
                            'status' => $result['status'],
                        ]);

                        $message = "$today, $company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$result['status']}, {$result['status_time']}";
                        Helper::writeLog("tracking/{$company}_success", $message);
                    }else{
                        $result_string = json_encode($result);
                        $message = "$today, $company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, $result_string";
                        Helper::writeLog("tracking/{$company}_fail", $message);
                    }
                } catch (\Exception $exception) {
                    $message = "$today, $company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$exception->getMessage()}";
                    Helper::writeLog("tracking/{$company}_exception", $message);
                }
            }
        });
    }
}
