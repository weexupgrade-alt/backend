<?php

namespace App\Console\Commands\Manuals\Sync;

use App\Helper;
use App\ShippingChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Jobs\SyncOrderLogisticsStatusJob;
use Illuminate\Support\Facades\Bus;

// @codingStandardsIgnoreStart
class SyncOrdersLogisticsStatusV3 extends Command
{
    protected $signature = 'manuals:sync:orders-logistics-status-v3';

    protected $description = '更新物流状态';

    private $config_files = [
        'us_dhl',
        'us_fedex',
        'us_osm',
        'us_ups',
        'us_exp',
        'us_asendia',
        'us_uniuni',
    ];

    private $days = 90;

    private function getChannelKeys()
    {
        $channel_keys = [];
        $shippingList = ShippingChannel::all();
        foreach ($this->config_files as $config) {
            // 从$shippingList取出 class 为 $config 的渠道配置
            $shipping_config = $shippingList->filter(function ($item) use ($config) {
                return strtolower($item->class) == strtolower($config);
            });
            foreach ($shipping_config as $channel) {
                if ($channel->getAttribute('disabled') !== null && $channel->getAttribute('disabled')) {
                    continue; // 被禁用的渠道不查询
                }
                //如果配置为void则跳出
                if ($channel->getAttribute('api') == 'void') {
                    continue;
                }
                $apiClass = config('shipping.api.' . $channel->getAttribute('api'))['class'];
                $channel_keys[$channel->getAttribute('key')] = $apiClass::CHANNEL_NAME;
            }
        }
        return $channel_keys;
    }

    public function handle()
    {
        // 生成唯一标识符
        $uniqueId = \Illuminate\Support\Str::uuid();

        // 记录开始时间
        $startTime = microtime(true);
        Helper::writeLog('memory-sync-logistics-v3', "startExec,uniqueId:{$uniqueId},startTime:" . date('Y-m-d H:i:s'));

        $channelKeys = $this->getChannelKeys();

        // 起始 id, 只读取 90 天的订单
        $startId = DB::table('outbound_orders')
            ->where('created_at', '>=', date('Y-m-d H:i:s', strtotime('-' . $this->days . ' days')))
            ->orderBy('created_at')
            ->orderBy('id')
            ->first()
            ->id;

        $ordersCount = 0; //记录分发的查询总数
        //要读取的订单，应是：channel_keys 在所属的物流公司的 channel 中； 其次是未有送达的订单
        DB::table('outbound_orders')->where('state', 'finished')
            ->where('id', '>=', $startId)
            ->whereNotNull('tracking_no')
            ->where(function ($query) {
                $query->whereNull('delivery_info')->orWhere('delivery_info', "<>", "送达");
            })
            ->orderBy('id')->chunkById(1000, function ($orders) use (&$ordersCount, $uniqueId, $channelKeys) {
                Helper::writeLog('memory-sync-logistics-v3', "读取到新一批订单,数量:" . count($orders) . ", 当前内存占用：" . memory_get_usage(true) / 1024 / 1024 . " MB");

                // 过滤掉不需要的渠道； 这个过滤原本是在 where 条件中，但是因为 where 条件中的 in 较多的选项，会导致查询变慢
                // 为了不影响查询速度所以先查询出来，再过滤
                $orders = $orders->filter(function ($order) use ($channelKeys) {
                    Helper::writeLog('memory-sync-logistics-v3', 'orderId - ' . $order->id . ' - channel - ' . $order->shipping_channel_key . ' - in channels - ' . (int)in_array($order->shipping_channel_key, array_keys($channelKeys)));
                    return in_array($order->shipping_channel_key, array_keys($channelKeys));
                });

                $queue = 'sync_order_logistics_status';

                // 先收集所有任务
                $allJobs = [];
                $orderChunks = $orders->chunk(50); // 更小的批次

                foreach ($orderChunks as $chunk) {
                    // 收集当前批次的所有任务
                    foreach ($chunk as $order) {
                        $company = $channelKeys[$order->shipping_channel_key];
                        $allJobs[] = (new SyncOrderLogisticsStatusJob($order, $company, $uniqueId))
                            ->onQueue($queue);
                    }
                }

                // 所有任务收集完毕后，创建批处理并dispatch
                Bus::batch($allJobs)
                    ->name($queue)
                    ->onQueue($queue)
                    ->dispatch();

                $ordersCount += count($orders);
            });

        // 记录结束时间
        $endTime = microtime(true);
        // 计算执行时长（秒）
        $executionTime = $endTime - $startTime;
        Helper::writeLog('memory-sync-logistics-v3', "execEnd,uniqueId:{$uniqueId},endTime:" . date('Y-m-d H:i:s') . ",executionTime: {$executionTime} seconds,ordersCount：{$ordersCount}");

        return 0;
    }
}
// @codingStandardsIgnoreEnd
