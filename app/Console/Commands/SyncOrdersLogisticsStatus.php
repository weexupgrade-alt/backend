<?php

namespace App\Console\Commands;

use App\Helper;
use App\OutboundOrder;
use App\UserStatement;
use App\WarehouseStorageRake;
use App\Services\Logistics\LogisticsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Console\Command;

class SyncOrdersLogisticsStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:orders-logistics-status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从DHL获取订单tracking状态';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    const USERNAME = 'pacificasiana.track';
    const PASSWORD = 'tbbaewpm';
    const CLIENT_ID = '35515';
    const PICKUP_ACCOUNT = '5329356';
    const DISTRIBUTION_CENTER = 'USORD1';

    const ENDPOINTS = [
        'get_token' => 'https://api.dhlglobalmail.com/v2/auth/access_token',
        'get_tack'  => 'https://api.dhlglobalmail.com/v2/mailitems/track'
    ];

    public static function getAccessTokenFromApiServer()
    {
        $params = [
            'username' => static::USERNAME,
            'password' => static::PASSWORD
        ];

        $url = static::ENDPOINTS['get_token'] . '?' . http_build_query($params);

        return json_decode(file_get_contents($url), true);
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        try {
            $this->ups();
            $this->fedex();
            $this->dhl();
            $this->usps();
            Helper::WriteLog('track_status', 'success');
        } catch (\Exception $exception) {
            Helper::WriteLog('track_status', $exception->getLine() . ", " . $exception->getMessage());
        }
    }

    public function ups()
    {
        $channel = "ups";
        $channelKey = "UPS_Grd";

        $orders = OutboundOrder::where('shipping_channel_key', $channelKey)
            ->where('delivered_time', null)
            ->where('state', OutboundOrder::STATE_FINISHED)
            ->get();

        foreach ($orders as $order) {
            if (!$order->tracking_no) {
                continue;
            }

            try {
                Helper::WriteLog('track_status', json_encode([$channel, $order->warehouse_id, $order->tracking_no]));
                $result = LogisticsService::getTrackingStatus($channel, $order->warehouse_id, $order->tracking_no);
            } catch (\Exception $exception) {
                Helper::WriteLog('track_status', $channelKey . ", " . $exception->getLine() . ", " . $exception->getMessage());
            }

            if (!isset($result["status"])) {
                continue;
            }

            $status = null;
            $statusTime = isset($result["status_time"]) ? $result["status_time"] : null;

            if ($result["status"] === "M") {
                $status = '已取件';
            } else if ($result["status"] === "P") {
                $status = '已接受';
            } else if ($result["status"] === "I") {
                $status = '在途';
            } else if ($result["status"] === "D") {
                $status = '送达';
            }

            if ($status) {
                $order->delivery_info = $status;
                $order->delivered_time = $statusTime;
                $order->save();
            }
        }
    }

    public function fedex()
    {
        $channel = "fedex";
        $channelKey = "FedEx";

        $orders = OutboundOrder::where('shipping_channel_key', $channelKey)
            ->where('delivered_time', null)
            ->where('state', OutboundOrder::STATE_FINISHED)
            ->get();

        foreach ($orders as $order) {
            if (!$order->tracking_no) {
                continue;
            }

            try {
                Helper::WriteLog('track_status', json_encode([$channel, $order->warehouse_id, $order->tracking_no]));
                $result = LogisticsService::getTrackingStatus($channel, $order->warehouse_id, $order->tracking_no);
            } catch (\Exception $exception) {
                Helper::WriteLog('track_status', $channelKey . ", " . $exception->getLine() . ", " . $exception->getMessage());
            }

            if (!isset($result["status"])) {
                continue;
            }

            $status = null;
            $statusTime = isset($result["status_time"]) ? $result["status_time"] : null;

            if ($result["status"] === "OC") {
                $status = '已取件';
            } else if ($result["status"] === "IT") {
                $status = '在途';
            } else if ($result["status"] === "OD") {
                $status = '外出投递';
            } else if ($result["status"] === "DL") {
                $status = '送达';
            }

            if ($status) {
                $order->delivery_info = $status;
                $order->delivered_time = $statusTime;
                $order->save();
            }
        }
    }

    public function usps()
    {
        $orders = OutboundOrder::whereIn('shipping_channel_key', [
            'ZIPTO_PS',
            'ZIPTO_LTWT',
            'ZIPTO_EXP_PLUS',
            'ZIPTO_EXP',
            'USPS_PM'
        ])
            ->where('delivered_time', null)
            ->where('state', OutboundOrder::STATE_FINISHED)
            ->get();

        foreach ($orders as $order) {
            if ($order->tracking_no) {
                $trackId = $order->tracking_no;
                $parmas = '<?xml version="1.0" encoding="UTF-8" ?><TrackRequest USERID="890PACIF5742"><TrackID ID="' . $trackId . '"></TrackID></TrackRequest>';
                $url = 'http://production.shippingapis.com/ShippingAPI.dll?API=TrackV2&xml=' . urlencode($parmas);

                $res = file_get_contents($url);

                $xml_parser = xml_parser_create();
                if (!xml_parse($xml_parser, $res, true)) {
                    throw new \Exception($res);
                }

                $xml = simplexml_load_string($res);
                if (isset($xml->TrackInfo->Error)) {
                    continue;
                }

                $data = [];
                if (isset($xml->TrackInfo->TrackDetail)) {
                    $data =  (array) $xml->TrackInfo->TrackDetail;
                }

                $summary = (array) $xml->TrackInfo->TrackSummary;
                if (isset($summary[0])) {
                    array_unshift($data, $summary[0]);
                }

                $data = array_reverse($data);
                $status = '';
                $i = 0;

                foreach ($data as $item) {
                    $item = ' ' . strtolower($item);

                    if (strpos($item, 'arrived shipping partner facility') !== false) {
                        $arr                          = explode(",", $item);
                        $order->arrived_shipping_time = $arr[2] . $arr[3] . $arr[4];
                        $order->save();
                        continue;
                    }

                    if (strpos($item, 'picked up') !== false) {
                        $status = '已取件';
                        $order->delivery_info = $status;
                        $order->save();
                    }

                    if (strpos($item, 'usps awaiting item') !== false) {
                        $status = '转运中';
                        $order->delivery_info = $status;
                        $order->save();
                    }

                    if (strpos($item, 'usps awaiting item') == false && $i == 0) {
                        $i++;
                        $status = 'USPS已接受';
                        $order->delivery_info = $status;
                        $order->save();
                    }

                    if (strpos($item, 'out for delivery') == false && strpos($item, 'delivered') == false) {
                        $status = '在途';
                        $order->delivery_info = $status;
                        $order->save();
                    }

                    if (strpos($item, 'out for delivery') !== false) {
                        $status = '外出投递';
                        $order->delivery_info = $status;
                        $order->save();
                    }

                    if (strpos($item, 'delivered') !== false) {
                        $status = '送达';
                        //获取送达时间

                        $values = explode(" ", $item);
                        $months = [
                            'january',
                            'february',
                            'march',
                            'april',
                            'may',
                            'june',
                            'july',
                            'august',
                            'september',
                            'october',
                            'november',
                            'december'
                        ];

                        foreach ($values as $key =>  $val) {
                            if (in_array($val, $months)) {
                                $deliveredAt = $val . " " . $values[$key + 1];
                                $order->delivered_time = rtrim($deliveredAt, ',');
                                $order->delivery_info = $status;
                                $order->save();
                                continue;
                            }
                        }
                    }
                }
            }
        }
    }

    public function dhl()
    {
        $orders = OutboundOrder::whereIn('shipping_channel_key', [
            'DHL_EC_Expedited',
            'DHL_EC_Expedited_PLUS',
            'DHL_EC_Expedited_Max',
            'DHL_GM_PACKET_PLUS',
            'DHL_GM_Parcel_Priority',
            'DHL_GM_Packet_Priority'
        ])
            ->where('delivered_time', null)
            ->where('state', OutboundOrder::STATE_FINISHED)
            ->where('created_at', '>', '2019-02-01')
            ->get();

        $tokenCacheKey = 'dhl_access_token';

        if (Cache::has($tokenCacheKey)) {
            $accesstoken =  Cache::get($tokenCacheKey);
        } else {
            $tokenResponse = static::getAccessTokenFromApiServer();

            $accesstoken = $tokenResponse['data']['access_token'];
            $expires_in = $tokenResponse['data']['expires_in'];

            Cache::put($tokenCacheKey, $accesstoken, $expires_in);
        }

        foreach ($orders as $order) {
            $params = [
                'number' => $order->tracking_no,
                'access_token' => $accesstoken,
                'client_id' => static::CLIENT_ID
            ];

            $url = static::ENDPOINTS['get_tack'] . '?' . http_build_query($params);

            $res = Helper::curl($url);
            $res = json_decode($res, true);

            if (isset($res['data'])) {
                $events = $res['data']['mailItems'][0]['events'][0];
                $item = ' ' . strtolower($events['description']);

                $status = '转运中';

                if (strpos($item, 'picked up') !== false) {
                    $status = '已取件';
                }

                if (strpos($item, 'arrived usps facility') !== false) {
                    $status = 'USPS已接受';
                }

                if (strpos($item, 'out for delivery') == false && strpos($item, 'delivered') == false && strpos($item, 'arrived usps facility') == false) {
                    $status = '在途';
                }

                if (strpos($item, 'out for delivery') !== false) {
                    $status = '外出投递';
                }

                if (strpos($item, 'delivered') !== false) {
                    $status = '送达';
                    //获取送达时间
                    $deliveredAt = $events['date'] . " " . $events['time'];
                    $order->delivered_time = $deliveredAt;
                }

                $order->delivery_info = $status;
                $order->save();
            }
        }
    }
}
