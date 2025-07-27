<?php

namespace App\Console\Commands\Manuals\Sync;

use App\Helper;
use App\Models\OutboundOrderLogistics;
use App\OrderAddress;
use App\OutboundOrder;
use App\Services\Internal\Logistics\LogisticsService;
use App\ShippingChannel;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class SyncOrdersLogisticsStatusV2 extends Command
{
    protected $signature = 'manuals:sync:orders-logistics-status-v2 {--shipping_channel=} ';

    protected $description = '更新物流状态';

    private $config_files = [
        'us_dhl',
        'us_fedex',
        'us_osm',
        'us_ups',
        //'us_exp',
        'us_asendia',
    ];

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
        Helper::writeLog('memory-sync-logistics', "startExec,uniqueId:{$uniqueId},startTime:" . date('Y-m-d H:i:s'));

        //增加可选参数，可手动传入指定渠道配置文件
        $shippingChannel = $this->option('shipping_channel');
        Helper::writeLog('memory-sync-logistics', "uniqueId:{$uniqueId},execChannel:{$shippingChannel}");
        if ($shippingChannel) {
            $this->config_files = [];
            /** @psalm-suppress InvalidScalarArgument */
            $shippingChannels = explode(",", $shippingChannel);
            foreach ($shippingChannels as $val) {
                $this->config_files[] = $val;
            }
        }
        $channelKeys = $this->getChannelKeys();
        $today = date('Y-m-d');

        // 起始 id, 只读取 6月内的订单
        $startId = DB::table('outbound_orders')
            ->where('created_at', '>=', date('Y-m-d H:i:s', strtotime('-6 month')))
            ->orderBy('created_at')
            ->orderBy('id')
            ->first()
            ->id;

        //要读取的订单，应是：channel_keys 在所属的物流公司的 channel 中； 其次是未有送达的订单
        DB::table('outbound_orders')->where('state', 'finished')
            ->where('id', '>=', $startId)
            ->whereNotNull('tracking_no')
            ->where(function ($query) {
                $query->whereNull('delivery_info')->orWhere('delivery_info', "<>", "送达");
            })
            ->orderBy('id')->chunkById(300, function ($orders) use ($today, $channelKeys) {
                Helper::writeLog('memory-sync-logistics', "读取到新一批300个订单, 当前内存占用：" . memory_get_usage(true) / 1024 / 1024 . " MB");

                // 过滤掉不需要的渠道； 这个过滤原本是在 where 条件中，但是因为 where 条件中的 in 较多的选项，会导致查询变慢
                // 为了不影响查询速度所以先查询出来，再过滤
                $orders = $orders->filter(function ($order) use ($channelKeys) {
                    Helper::writeLog('memory-sync-logistics', 'orderId - ' . $order->id . ' - channel - ' . $order->shipping_channel_key . ' - in channels - ' . (int)in_array($order->shipping_channel_key, array_keys($channelKeys)));
                    return in_array($order->shipping_channel_key, array_keys($channelKeys));
                });

                foreach ($orders as $order) {
                    gc_collect_cycles();
                    $diff_time = 0;
                    try {
                        $company = $channelKeys[$order->shipping_channel_key];
                        if ($this->specialContinueOrder($order, $company)) {
                            Helper::writeLog('memory-sync-logistics', 'special continue - company - ' . $company . ' - warehouesId - ' . $order->warehouse_id . ' - trackingNo - ' . $order->tracking_no);
                            continue;
                        }

                        $start_time = microtime(true);
                        $events = LogisticsService::getTrackingStatusV2($company, $order->warehouse_id, $order->tracking_no);

                        Helper::writeLog('memory-sync-logistics', 'company - ' . $company . ' - warehouesId - ' . $order->warehouse_id . ' - trackingNo - ' . $order->tracking_no);
                        Helper::writeLog('memory-sync-logistics', 'events - ' . json_encode($events));

                        $result = $events[0] ?? [];
                        $end_time = microtime(true);
                        $diff_time = floor(($end_time - $start_time) * 1000);

                        if (isset($result['event_cn_description']) && isset($result['event_time'])) {
                            $this->updateLogistics($order->id, $result);
                            if (empty($result['event_cn_description'])) { //有的可能正常响应（dhl），但是状态为空，记录该情况，然后跳过
                                $message = "$diff_time,$today,$company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$result['event_cn_description']}, {$result['event_time']}";
                                Helper::writeLog("tracking/{$company}_success", $message);
                                $this->updateFinished9Month($order, $company);
                                continue;
                            }

                            //使用 firstOrCreate 防止重复写入数据
                            // 重新对 events 排序，时间最早的先插入
                            krsort($events);
                            foreach ($events as $event) {
                                OutboundOrderLogistics::firstOrCreate([
                                    'orderable_id'          => $order->id,
                                    'orderable_type'        => 'App\OutboundOrder',
                                    'channel'               => $company,
                                    'channel_key'           => $order->shipping_channel_key,
                                    'city'                  => $event['city'],
                                    'state'                 => $event['state'],
                                    'country'               => $event['country'],
                                    'country_code'          => $event['country_code'],
                                    'postal_code'           => $event['postal_code'],
                                    'time_zone'             => $event['time_zone'],
                                    'event_time'            => $event['event_time'],
                                    'event_code'            => $event['event_code'],
                                    'event_description'     => mb_strtolower($event['event_description']),
                                    'event_cn_description'  => $event['event_cn_description'],
                                ]);
                            }

                            $message = "$diff_time,$today,$company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$result['event_cn_description']}, {$result['event_time']}";
                            Helper::writeLog("tracking/{$company}_success", $message);
                        } else {
                            $result_string = json_encode($result);
                            $message = "$diff_time,$today, $company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, $result_string";
                            Helper::writeLog("tracking/{$company}_fail", $message);
                            $this->updateFinished9Month($order, $company);
                        }
                    } catch (\Exception $exception) {
                        $message = "$diff_time,$today,$company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$exception->getMessage()}";
                        Helper::writeLog("tracking/{$company}_exception", $message);
                        $this->updateFinished9Month($order, $company);
                    }
                }
            });

        // 记录结束时间
        $endTime = microtime(true);
        // 计算执行时长（秒）
        $executionTime = $endTime - $startTime;
        Helper::writeLog('memory-sync-logistics', "execEnd,uniqueId:{$uniqueId},endTime:" . date('Y-m-d H:i:s') . ",executionTime: {$executionTime} seconds");
    }

    // 如果之前没获取过，并且是超过9个月了，那么更新为已送达状态
    private function updateFinished9Month($order, $company)
    {
        if (strtotime($order->created_at) < strtotime('-9 months') && $order->delivery_info == null) {
            //送达时间设置为订单创建时间的五天后
            $date = date('Y-m-d', strtotime($order->created_at) + 5 * 24 * 60 * 60);
            $this->updateLogistics($order->id, ['event_cn_description' => '送达', 'event_time' => $date]);
            $shipTo = OrderAddress::query()
                ->where('orderable_id', $order->id)
                ->where('orderable_type', OutboundOrder::class)
                ->first();

            OutboundOrderLogistics::create([
                'orderable_id'          => $order->id,
                'orderable_type'        => 'App\OutboundOrder',
                'channel'               => $company,
                'channel_key'           => $order->shipping_channel_key,
                'city'                  => $shipTo->city,
                'state'                 => $shipTo->state,
                'country'               => $shipTo->country,
                'country_code'          => $shipTo->country,
                'postal_code'           => $shipTo->postal_code,
                'time_zone'             => OutboundOrderLogistics::$teateToTimeZone[$shipTo->state],
                'event_time'            => Carbon::parse($order->created_at)->addMonths(-9)->setTimezone('UTC')->toISOString(), // 设置为 UTC 时间
                'event_code'            => OutboundOrderLogistics::CODE_DELIVERED['code'],
                'event_description'     => OutboundOrderLogistics::CODE_DELIVERED['en'],
                'event_cn_description'  => OutboundOrderLogistics::CODE_DELIVERED['cn'],
            ]);
            $message = "$order->id, $order->created_at, $company,$order->shipping_channel_key, $order->tracking_no, 状态更新为送达";
            Helper::writeLog('track_update_finished', $message);
        }
    }

    /**
     * 处理特殊跳过不需要处理的订单
     * @param $order
     * @param $company
     * @return bool
     */
    private function specialContinueOrder($order, $company): bool
    {
        //osm超过4个月（120天）就无法获取到物流信息，所以4个月（120天）前的订单跳过。
        if ($company == 'osm' && strtotime($order->created_at) < strtotime('-120 days')) {
            return true;
        }
        return false;
    }

    /**
     * @param $id
     * @param array $result
     * @return void
     */
    private function updateLogistics($id, $result)
    {
        /** @var OutboundOrder $order */
        $order = OutboundOrder::find($id);
        $order->removeCreateEventListen();
        if ($order->delivery_info == $result['event_cn_description']) { // 避免多一次无用数据库更新
            return;
        }
        $order->delivery_info = $result['event_cn_description'];
        if ($result['event_cn_description'] == '送达') { // 送达才记录送达时间
            $order->delivered_time = $result['event_time'];
        }
        $order->save();
    }
}
// @codingStandardsIgnoreEnd
