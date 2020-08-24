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
        $users = User::all();

        foreach ($users as $user) {
            $orders = OutboundOrder::where('user_id', $user->id)
                ->where('shipping_channel_key', 'UPS_Grd')
                ->where('state', OutboundOrder::STATE_FINISHED)
                ->where('created_at', '>=', '2020-05-01 00:00:00')
                ->where('created_at', '<', '2020-09-01 00:00:00')
                ->get();

            $count = count($orders);

            if ($count == 0) continue;

            $noPrice = 0;
            $charge = 0;

            foreach ($orders as $order) {
                if (!isset($order->priceTable) || !isset($order->priceTable['sum'])) {
                    $this->error("No PriceTable " . $order->orderId);
                    $noPrice++;
                    continue;
                }

                $charge += $order->priceTable['sum'];
            }

            $this->line($user->id . ", " . $count . ", " . $noPrice . ", " . $charge);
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
