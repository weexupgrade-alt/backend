<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\InventoryLog;
use App\OutboundOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use League\Csv\Reader;
use LogicException;

class SendShippingRequest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'send:shipping-request {--p=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动发送请求到渠道';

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
        ini_set('memory_limit', '8G');

        $orders = \App\OutboundOrder::where('user_id', 81911)->where('state', 'sorted')->get();
        foreach($orders as $o) {
            $o->delete();
        }
        exit();

        $upsextra = [
            [
                'over_long_weight' => 120,
                'over_long' => 13.5,
                'over_weight' => 18.5,
            ],
            [
                'over_long_weight' => 200,
                'over_long' => 21,
                'over_weight' => 18.5,
            ],
            [
                'over_long_weight' => 160,
                'over_long' => 22.5,
                'over_weight' => 17.5,
            ],
            [
                'over_long_weight' => 160,
                'over_long' => 17.5,
                'over_weight' => 22.5,
            ],
        ];
        $fedexextra = [
            [
                'over_long_weight' => 80,
                'over_long' => 10,
                'over_weight' => 15,
            ],
            [
                'over_long_weight' => 160,
                'over_long' => 17.5,
                'over_weight' => 15,
            ],
            [
                'over_long_weight' => 160,
                'over_long' => 22.5,
                'over_weight' => 17.5,
            ],
            [
                'over_long_weight' => 160,
                'over_long' => 17.5,
                'over_weight' => 22.5,
            ],
        ];

        $orders = \App\OutboundOrder::where('state', \App\OutboundOrder::STATE_FINISHED)
            ->where('created_at', '>=', '2022-10-03 00:00:00')
            ->where('created_at', '<', '2022-11-17 00:00:00')
            ->whereIn('shipping_channel_key', ['FedEx_GRD', 'UPS_GRD'])
            ->get();
        foreach($orders as $f => $o) {
            if ($f == 0) {
                $this->line(implode(',', [
                    "ID",
                    "OrderID",
                    "ShippingChannelKey",
                    "Tracking",
                    "UserID",
                    "WarehouseID",
                    "ScanOrderAt",
                    "CreatedAt",
                    "OrderType",
                    "State",
                    "isOverLong",
                    "PlanOverLong",
                    "ActualOverLong",
                    "isOverWeight",
                    "PlanOverWeight",
                    "ActualOverWeight",
                    "isOverLongWeight",
                    "PlanOverLongWeight",
                    "ActualOverLongWeight",
                    "basePrice",
                    "extraPrice",
                    "remoteExtraPrice",
                ]));
            }
            $meta = $o->charged_meta;
            if (!$meta) {
                $this->line($o->orderId." charged meta not found...");
                continue;
            }

            $isOverLong = $meta['over_long'];
            $isOverWeight = $meta['over_weight'];
            $isOverLongWeight = $meta['over_long_weight']>0;

            $basePrice = $meta['base_shipping_charge'];
            $extraPrice = $meta['extra_shipping_charge'];
            $remoteExtraPrice = $meta['remote_extra_shipping_charge'];

            $this->line("====>".json_encode($meta));
            if (!$extraPrice) {
                continue;
            }

            $extras = [];
            if ($o->shipping_channel_key == 'FedEx_GRD') {
                $extras = $fedexextra;
            }
            if ($o->shipping_channel_key == 'UPS_GRD') {
                $extras = $upsextra;
            }

            $foundkey = -1;
            foreach($extras as $key => $i) {
                $overlongweight = $i['over_long_weight'];
                $overlong = $i['over_long'];
                $overweight = $i['over_weight'];

                $prices = [];
                if ($isOverLongWeight) {
                    $prices[] = $overlongweight;
                }
                if ($isOverLong) {
                    $prices[] = $overlong;
                }
                if ($isOverWeight) {
                    $prices[] = $overweight;
                }
                if (max($prices) == $extraPrice){
                    $foundkey = $key;
                    break;
                }
            }

            $planoverlongweight = $extras[$foundkey]['over_long_weight'];
            $actualoverlongweight = 160;
            $planoverlong = $extras[$foundkey]['over_long'];
            $actualoverlong = 17.5;
            $planoverweight = $extras[$foundkey]['over_weight'];
            $actualoverweight = 22.5;

            $this->line(implode(',', [
                $o->id,
                $o->orderId,
                $o->shipping_channel_key,
                $o->tracking_no,
                $o->user_id,
                $o->warehouse_id,
                $o->scan_order_at,
                $o->created_at,
                $o->order_type,
                $o->state,
                $isOverLong,
                $planoverlong,
                $actualoverlong,
                $isOverWeight,
                $planoverweight,
                $actualoverweight,
                $isOverLongWeight,
                $planoverlongweight,
                $actualoverlongweight,
                $basePrice,
                $extraPrice,
                $remoteExtraPrice,
            ]));
        }

        exit();

        // $authData = [
        //     'client_id' => 'b9uSEuuiACV2x2lMm6C62w',
        //     'client_secret' => 'JLN4KIM_yrJ2e_dbj9bOywqk41NdvCJw-C5V41rpNjeHGGEm2Z13jcadRMNG3dwMq0MsOwc_aj7m5_xkrYmO4w',
        // ];
        $authData = [
            'client_id' => 'VN3SkrC4cSt0Vhccdr-eGg',
            'client_secret' => '5noSbvY69LKJt76uVT8jzPc2uEJO4ni3bc3YsWXu9IseY8nZft4QzPftSEsYQy1oVSpzQZAiK3W6o9MVVbH1rQ',
        ];
        $service = new WayfairService($authData['client_id'], $authData['client_secret']);
        $this->line(json_encode($service->getOrders()));
        // $this->line(json_encode($service->acceptOrder("CA270532548", "GROUND")));
        // $this->line(json_encode($service->getLabel("CA270532548")));

        // [2020-08-07 17:12:19] develop.INFO: [Wayfair] Request: {"query":"mutation acceptOrder($poNumber: String!, $shipSpeed: ShipSpeed!, $lineItems: [AcceptedLineItemInput!]!) {    purchaseOrders {        accept(          poNumber: $poNumber,          shipSpeed: $shipSpeed,          lineItems: $lineItems        ) {        id,        handle,        status,        submittedAt,        completedAt        }    }}","variables":{"poNumber":"CS256754024","shipSpeed":"GROUND","lineItems":[{"partNumber":"EISWAU1003AA2","quantity":"1","unitPrice":"27","estimatedShipDate":"2020-08-08 10:16:44.000000 -04:00"}]}}
        // [2020-08-07 17:13:05] develop.INFO: [Wayfair] Response: {"data":{"purchaseOrders":{"accept":{"id":"116058","handle":"BB29B36C-CD84-4284-8B2C-944E4583A175","status":"NEW","submittedAt":"2020-08-07 09:13:02.7900 +00:00","completedAt":null}}}}

        // $service = new WalmartService();
        // $this->line($service->getReleasedOrders());
    }
}

class TempOutboundOrder implements \App\ShippingOrderInterface
{
    public $orderId;
    public $length;
    public $width;
    public $height;
    public $order_type;

    protected $order;

    public function __construct($order)
    {
        $this->order = $order;
        $this->orderId = $order['orderId'];

        $this->length = $order['length'];
        $this->width = $order['width'];
        $this->height = $order['height'];

        $this->order_type = 'direct_order';
    }

    public function shipFromAddress()
    {
        return $this->order['shipFrom'];
    }

    public function shipToAddress()
    {
        return $this->order['shipTo'];
    }

    public function shipItems()
    {
    }

    public function references()
    {
    }

    public function weightG()
    {
        return $this->order['weight'];
    }

    public function itemsWeight()
    {
        // TODO: Implement itemsWeight() method.
    }

    public function calcVolume()
    {
    }

    public function getShippingChannel()
    {
    }

    public function getShippingChannelMeta()
    {
    }

    public function getWarehouseId()
    {
    }

    public function getOrderType()
    {
        return OutboundOrder::class;
    }

    public function getOrderId()
    {
    }

    public function isSigcon()
    {
    }

    public function getBillThirdParty()
    {
    }
}
