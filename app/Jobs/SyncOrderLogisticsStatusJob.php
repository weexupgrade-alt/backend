<?php

namespace App\Jobs;

use App\Helper;
use App\Models\OutboundOrderLogistics;
use App\OutboundOrder;
use App\Services\Internal\Logistics\LogisticsService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncOrderLogisticsStatusJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use Batchable;

    private $order;
    private $company;
    private $uniqueId;

    private $expireDays = 60;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($order, $company, $uniqueId)
    {
        $this->order = $order;
        $this->company = $company;
        $this->uniqueId = $uniqueId;
    }

    /**
     * Execute the job.
     *
     * @return int
     */
    public function handle()
    {
        $company = $this->company;
        $order = $this->order;
        $today = date('Y-m-d');
        $diff_time = 0;
        try {
            Helper::writeLog('memory-sync-logistics-v3', 'handle - uniqueId - ' . $this->uniqueId . ' - company - ' . $company . ' - warehouesId - ' . $order->warehouse_id . ' - trackingNo - ' . $order->tracking_no);

            $start_time = microtime(true);
            putenv("CURL_HTTP_REQUEST_TIMEOUT=15"); // 限制请求 vendor 的超时时间为 15 秒，避免任务超时失败推送飞书
            $events = LogisticsService::getTrackingStatusV2($company, $order->warehouse_id, $order->tracking_no);

            Helper::writeLog('memory-sync-logistics-v3', 'company - ' . $company . ' - warehouesId - ' . $order->warehouse_id . ' - trackingNo - ' . $order->tracking_no);
            Helper::writeLog('memory-sync-logistics-v3', 'events - ' . json_encode($events));

            $result = $events[0] ?? [];
            $end_time = microtime(true);
            $diff_time = floor(($end_time - $start_time) * 1000);

            if (isset($result['event_cn_description']) && isset($result['event_time'])) {
                $this->updateLogistics($order->id, $result);
                if (empty($result['event_cn_description'])) { //有的可能正常响应（dhl），但是状态为空，记录该情况，然后跳过
                    $message = "$diff_time,$today,$company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$result['event_cn_description']}, {$result['event_time']}";
                    Helper::writeLog("tracking/success", $message);
                    $this->updateExpired($order, $company);
                    return 0;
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
                Helper::writeLog("tracking/success", $message);
            } else {
                $result_string = json_encode($result);
                $message = "$diff_time,$today, $company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, $result_string";
                Helper::writeLog("tracking/fail", $message);
                $this->updateExpired($order, $company);
            }
        } catch (\Exception $exception) {
            $message = "$diff_time,$today,$company,$order->shipping_channel_key, $order->tracking_no,$order->id, $order->created_at, {$exception->getMessage()}";
            Helper::writeLog("tracking/exception", $message);
            $this->updateExpired($order, $company);
        }

        return 0;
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
        // @codingStandardsIgnoreLine
        if ($result['event_cn_description'] == '送达') { // 送达才记录送达时间
            $order->delivered_time = $result['event_time'];
        }
        $order->save();
    }

    // 超过 60 天未获取到物流信息
    private function updateExpired($order, $company)
    {
        if (strtotime($order->created_at) < strtotime('-' . $this->expireDays . ' days') && $order->delivery_info == null) {
            /** @var OutboundOrder $order */
            $order = OutboundOrder::find($order->id);
            $order->removeCreateEventListen();
            $order->delivery_expired = true;
            $order->save();
            $message = "$order->id, $order->created_at, $company,$order->shipping_channel_key, $order->tracking_no, 物流过期，超过60天未获取到物流信息";
            Helper::writeLog('track_update_finished', $message);
        }
    }
}
