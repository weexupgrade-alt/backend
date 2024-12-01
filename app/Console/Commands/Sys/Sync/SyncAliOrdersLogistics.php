<?php

namespace App\Console\Commands\Sys\Sync;

use App\Helper;
use App\ReturnOrder;
use App\Services\Sales\AliExpressService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * @deprecated https://github.com/zipto/backend-app/issues/2199#issuecomment-1911547370
 */
class SyncAliOrdersLogistics extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:sync:ali-order-logistics';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步ali订单物流信息';

    protected $UPSShippingStatus = [
        'M' => AliExpressService::ALI_LOGISTICS_STATUS_SHIPPING,
        'P' => AliExpressService::ALI_LOGISTICS_STATUS_RECEIVECODE,
        'I' => AliExpressService::ALI_LOGISTICS_STATUS_ONTHEWAY,
        'D' => AliExpressService::ALI_LOGISTICS_STATUS_SIGNED,
    ];

    protected $FedexShippingStatus = [
        'OC' => AliExpressService::ALI_LOGISTICS_STATUS_SHIPPING,
        'IT' => AliExpressService::ALI_LOGISTICS_STATUS_ONTHEWAY,
        'OD' => AliExpressService::ALI_LOGISTICS_STATUS_DISPATCHING,
        'DL' => AliExpressService::ALI_LOGISTICS_STATUS_SIGNED,
    ];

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
     * @return void
     */
    public function handle()
    {
        Helper::deprecatedLog('SyncAliOrderLogistics');
        $this->info("[" . date('Y-m-d H:i:s') . "] " . "start script time : " . date('Y-m-d H:i:s'));

        $aliService = new AliExpressService();
        $logfile = "ali_order_logistics";

        // 获取ali 未上架订单，更新获取物流信息
        ReturnOrder::query()->select([
            'id',
            'warehouse_id',
            'tracking_no',
            'shipping_channel_key',
            'extend_info',
        ])->where('source', ReturnOrder::SOURCE_ALI)
            ->where('state', ReturnOrder::STATE_CONFIRMED)
            ->where('created_at', '>=', date('Y-m-d H:i:s', strtotime('-6 month')))
            ->orderBy('id')
            ->chunkById(500, function ($orders) use ($logfile, $aliService) {
                // 获得当前内存使用情况
                $memory = "[" . date('Y-m-d H:i:s') . "] " . "memory_get_usage: " . memory_get_usage(true) / 1024 / 1024 . " MB";
                Helper::writeLog($logfile, $memory);

                foreach ($orders as $order) {
                    $this->info("\n");
                    $this->info("[" . date('Y-m-d H:i:s') . "] " . "order: id:{$order->id},tracking:{$order->tracking_no}");

                    // 获取物流信息
                    $response = $this->getLogistics($order);

                    $responseBody = $response->json();
                    $this->info("[" . date('Y-m-d H:i:s') . "] " . "get logistics success: " . json_encode($responseBody));
                    if (!$response->ok()) {
                        $this->error("[" . date('Y-m-d H:i:s') . "] " . "error: 获取物流信息异常: status:" . $response->status() . ",error:" . json_encode($responseBody));
                        continue;
                    }

                    if (!key_exists('status', $responseBody)) {
                        $this->error("[" . date('Y-m-d H:i:s') . "] " . "error2: 获取物流信息异常: undefined status error:" . json_encode($responseBody));
                        continue;
                    }

                    $logisticsStatus = $responseBody['status'];
                    $logisticsStatusTime = $responseBody['status_time'];

                    // 保存物流信息
                    $this->updateOrderLogistics($logisticsStatus, $logisticsStatusTime, $order);

                    // 转换至ali的物流状态
                    $info = $order->extend_info;
                    $aliLogisticsStatus = $this->getAliLogisticsStatus($logisticsStatus, $order->shipping_channel_key);
                    $traceList = [];

                    // TODO 2022-03-03 不再发送所有轨迹信息，只发最新的一条
                    // foreach ($info['logistics'] as $item) {
                    //     $traceList[] = [
                    //         "logisticsDate" => $item['updated_at'], // Y
                    //         "traceStatus" => $this->getAliLogisticsStatus($item['status'], $order->shipping_channel_key),
                    //     ];
                    // }

                    if (isset($info['logistics'])) {
                        $last = collect($info['logistics'])->sortByDesc('updated_at')->first();
                        $traceList[] = [
                            "logisticsDate" => $last['updated_at'],
                            "traceStatus" => $this->getAliLogisticsStatus($last['status'], $order->shipping_channel_key),
                        ];
                    }

                    // 推送物流信息给ali
                    if ($aliLogisticsStatus) {
                        $params = [[
                            "waybillNo" => $order->tracking_no, // tracking
                            "Orderflag" => "1",
                            "storeCode" => "WMWHSE15", //
                            "logisticsStatus" => $aliLogisticsStatus, // Y
                            "weight" => "1", // Y
                            "ReceivedDate" => date("Y-m-d H:i:s"), // Y
                            "traceList" => $traceList,
                        ]];
                        $response = $aliService->getLogistics($params);

                        $this->info("[" . date('Y-m-d H:i:s') . "] " . "sync ali logistics: " . json_encode($response));
                    }
                }
            });
    }

    protected function getLogistics($order)
    {
        // 获取物流信息
        $channel = 'ups';
        if ($order->shipping_channel_key == 'FedEx_GRD') {
            $channel = 'fedex';
        }

        return Http::withHeaders(['Content-Type: application/json'])
            ->post(config('services.logistics.server_uri') . "/v1/{$channel}/track", [
                'tracking' => $order->tracking_no,
                'meta' => [
                    'warehouse_id' => $order->warehouse_id,
                ],
            ]);
    }

    protected function updateOrderLogistics($status, $logisticsStatusTime, $order)
    {
        // 更新order的物流信息
        $info = $order->extend_info;
        $info['logistics'][] = [
            'status' => $status,
            'status_time' => $logisticsStatusTime,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $order->extend_info = $info;
        $order->save();
    }

    protected function getAliLogisticsStatus($status, $channel)
    {
        $aliStatus = '';
        switch ($channel) {
            case "FedEx_GRD":
                if (isset($this->FedexShippingStatus[$status])) {
                    $aliStatus = $this->FedexShippingStatus[$status];
                }
                break;
            case "UPS_GRD":
                if (isset($this->UPSShippingStatus[$status])) {
                    $aliStatus = $this->UPSShippingStatus[$status];
                }
                break;
        }

        return $aliStatus;
    }
}
