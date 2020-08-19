<?php

namespace App\Console\Commands\Manuals;

use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\ERP\WalmartService;
use App\Services\ERP\WayfairService;
use App\User;
use App\Services\Logistics\Ups;
use Illuminate\Console\Command;

class SendShippingRequest extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'send:shipping-request';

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
        // $orders = OutboundOrder::where('shipping_channel_key', 'ZIPTO_EXP')->where('warehouse_id', 1)->where('created_at', '>=', '2019-10-01 00:00:00')->where('created_at', '<=', '2019-10-18 23:59:59')->get();
        // foreach ($orders as $order) {
        //     $contact = str_replace(',', ' ', trim($order->shipTo->contact_name));
        //     $sku = str_replace(["\r\n", "\r", "\n"], '', trim($order->itemsToDescription('SKU')));
        //     $city = trim($order->shipTo->state);
        //     $street1 = trim($order->shipTo->street1);
        //     $postalCode = trim($order->shipTo->postal_code);

        //     $this->line("{$order->id},{$order->user_id},{$order->orderId},{$order->tracking_no},{$contact},{$sku},{$order->weight},{$street1},{$postalCode},{$order->ref_no},{$order->shipping_channel_key},{$city},{$order->created_at},{$order->state},{$order->delivery_info},{$order->delivered_time}");
        // }

        // $orders = OutboundOrder::where('state', 'uncharged')->get();
        // foreach ($orders as $order) {
        //     $priceTable = $order->price_table;
        //     if (!isset($priceTable['error'])) {
        //         $this->line("{$order->orderId} Has PriceTable...");
        //         continue;
        //     }

        //     $this->line("{$order->orderId} Update ShippingChannel...");
        //     if ($order->shipping_channel_key == 'ZIPTO_EXP') {
        //         $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
        //     } elseif ($order->shipping_channel_key == 'ZIPTO_EXP_PLUS') {
        //         $order->shipping_channel_key = 'ZIPTO_EXP';
        //     }

        //     $order->save();
        // }

        $trackings = [
            '9261290240789700000901',
            '9274890240789700000594',
            '9274890240789700001027',
            '9261290240789700000130',
            '9261290240789700000239',
            '9274890240789700001201',
            '9261290240789700000710',
            '9261290240789700000369',
            '9274890240789700001232',
            '9274890240789700001126',
            '9274890240789700000761',
            '9261290240789700000543',
            '9274890240789700000464',
            '9261290240789700001274',
            '9274890240789700000198',
            '9274890240789700000396',
            '9274890240789700000488',
            '9274890240789700000617',
            '9261290240789700000352',
            '9274890240789700000341',
            '9274890240789700000976',
            '9261290240789700000475',
            '9274890240789700001041',
            '9274890240789700000501',
            '9261290240789700000185',
            '9261290240789700000642',
            '9274890240789700000471',
            '9261290240789700000741',
            '9274890240789700000181',
            '9274890240789700001225',
            '9261290240789700000192',
            '9261290240789700000208',
            '9274890240789700000242',
            '9274890240789700000389',
            '9274890240789700000631',
            '9261290240789700000772',
            '9274890240789700000358',
            '9274890240789700000457',
            '9274890240789700001010',
            '9261290240789700000284',
            '9274890240789700000426',
            '9261290240789700000277',
            '9261290240789700001380',
            '9274890240789700000402',
            '9274890240789700000563',
            '9274890240789700001157',
            '9274890240789700000136',
            '9274890240789700000495',
            '9274890240789700000532',
            '9274890240789700000662',
            '9274890240789700000679',
            '9261290240789700000734',
            '9274890240789700000297',
            '9274890240789700000990',
            '9261290240789700000154',
            '9261290240789700000390',
            '9274890240789700001218',
            '9274890240789700000334',
            '9274890240789700000839',
            '9261290240789700000321',
            '9274890240789700000419',
            '9274890240789700000792',
            '9274890240789700000440',
            '9274890240789700000822',
            '9274890240789700001188',
            '9274890240789700000235',
            '9274890240789700000310',
            '9274890240789700000570',
            '9274890240789700000624',
            '9274890240789700000266',
            '9274890240789700000518',
            '9261290240789700000161',
            '9261290240789700001298',
            '9274890240789700000747',
            '9274890240789700001089',
            '9274890240789700000556',
            '9274890240789700000280',
            '9274890240789700000860',
            '9274890240789700000983',
            '9274890240789700001171',
            '9274890240789700000129',
            '9274890240789700000600',
            '9261290240789700000222',
            '9274890240789700000365',
            '9274890240789700000815',
            '9261290240789700000789',
            '9274890240789700000204',
            '9274890240789700000969',
            '9261290240789700000215',
            '9261290240789700000260',
            '9261290240789700000291',
            '9261290240789700000338',
            '9261290240789700000383',
            '9261290240789700000703',
            '9261290240789700000727',
            '9274890240789700000150',
            '9274890240789700000228',
            '9274890240789700000778',
            '9261290240789700000307',
            '9261290240789700001410',
            '9274890240789700000686',
            '9261290240789700000888',
            '9274890240789700000372',
            '9274890240789700001249',
            '9261290240789700000123',
            '9261290240789700001250',
            '9274890240789700001003',
            '9261290240789700000178',
            '9261290240789700000635',
            '9261290240789700000116',
            '9261290240789700000567',
            '9274890240789700000112',
            '9274890240789700000259',
            '9274890240789700000648',
            '9274890240789700001133',
            '9261290240789700000253',
            '9261290240789700000697',
            '9274890240789700000303',
            '9261290240789700000147',
            '9274890240789700000273',
            '9274890240789700000655',
            '9274890240789700000785',
            '9274890240789700001102',
            '9261290240789700000246',
            '9261290240789700001397',
            '9274890240789700000549',
            '9274890240789700000587',
            '9274890240789700000921',
            '9274890240789700001119',
            '9261290240789700001304',
            '9274890240789700000716',
            '9274890240789700001096',
            '9261290240789700000420',
            '9274890240789700000143',
            '9274890240789700000211',
            '9274890240789700000525',
            '9274890240789700001034',
            '9261290240789700000765',
            '9261290240789700000680',
            '9261290240789700000758',
            '9274890240789700000433',
            '9274890240789700000808',
            '9274890240789700000846',
            '9274890240789700001065',
            '9274890240789700001140',
        ];

        foreach ($trackings as $tracking) {
            $orders = OutboundOrder::where('tracking_no', $tracking)->whereIn('state', ['draft', 'waiting_for_sort', 'sorting'])->get();
            if (count($orders) < 1) {
                $this->line("Skip $tracking");
                continue;
            }
            foreach ($orders as $order) {
                try {
                    $order->validateOrderItems();
                    $order->validateShippingChannel();
                    $order->getLabel();
                    $this->line("[{$tracking}] -> {$order->orderId},{$order->state} getLabel Successed...");
                } catch (\Exception $ex) {
                    $this->line("[{$tracking}] -> {$order->orderId},{$order->state} getLabel Failed..." . $ex->getMessage());
                }
            }
        }

        exit();

        $service = new WalmartService();
        $this->line(json_encode($service->getReleasedOrders()));
        // $service = new WayfairService();
        // $this->line(json_encode($service->getOrders()));
        // $this->line(json_encode($service->acceptOrder("CS256754024", "GROUND")));
        // [2020-08-07 17:12:19] develop.INFO: [Wayfair] Request: {"query":"mutation acceptOrder($poNumber: String!, $shipSpeed: ShipSpeed!, $lineItems: [AcceptedLineItemInput!]!) {    purchaseOrders {        accept(          poNumber: $poNumber,          shipSpeed: $shipSpeed,          lineItems: $lineItems        ) {        id,        handle,        status,        submittedAt,        completedAt        }    }}","variables":{"poNumber":"CS256754024","shipSpeed":"GROUND","lineItems":[{"partNumber":"EISWAU1003AA2","quantity":"1","unitPrice":"27","estimatedShipDate":"2020-08-08 10:16:44.000000 -04:00"}]}}
        // [2020-08-07 17:13:05] develop.INFO: [Wayfair] Response: {"data":{"purchaseOrders":{"accept":{"id":"116058","handle":"BB29B36C-CD84-4284-8B2C-944E4583A175","status":"NEW","submittedAt":"2020-08-07 09:13:02.7900 +00:00","completedAt":null}}}}

        // $service = new WalmartService();
        // $this->line($service->getReleasedOrders());

        // try {
        //     $order = ReturnOrder::find(18);

        //     // $order->warehouse_id = 2;
        //     // $order->warehouse_id = 3;
        //     $order->warehouse_id = 7;
        //     $order->save();

        //     $channel = new Ups($order, [
        //         'Service' => [
        //             'Code' => '03'
        //         ],
        //         'Packing' => [
        //             'Code' => '02'
        //         ]
        //     ]);
        //     $result = $channel->getLabel();
        //     $this->line(json_encode($result));
        // } catch (\Exception $e) {
        //     $this->error($e->getMessage());
        // }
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

    function __construct($order)
    {
        $this->order = $order;
        $this->orderId = $order["orderId"];

        $this->length = $order["length"];
        $this->width = $order["width"];
        $this->height = $order["height"];

        $this->order_type = "direct_order";
    }

    public function shipFromAddress()
    {
        return $this->order["shipFrom"];
    }

    public function shipToAddress()
    {
        return $this->order["shipTo"];
    }

    public function shipItems()
    {
    }

    public function references()
    {
    }

    public function weightG()
    {
        return $this->order["weight"];
    }

    public function calcVolume()
    {
    }

    public function getShippingChannel()
    {
    }

    public function getWarehouseId()
    {
    }

    public function getOrderType()
    {
        return OutboundOrder::class;
    }
}
