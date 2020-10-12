<?php

namespace App\Console\Commands\Manuals;

use App\Audit;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use App\User;
use App\Services\Logistics\Ups;
use App\UserStatement;
use Carbon\CarbonPeriod;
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
        $commodity = \App\Commodity::where('barCode', '8147300038')->first();
        $items = \App\OrderItem::where('commodity_id', $commodity->id)->get();
        foreach ($items as $item) {
            $order = $item->orderable;
            if (!$order) {
                $this->line($item->orderable_id . 'not exists.');
                continue;
            }

            $order->disablePriceTableExists = true;
            $pt = $order->price_table;
            $ptNow = $order->getPriceTable();
            if (!isset($pt['sum']) || !isset($ptNow['sum'])) {
                $this->line($item->orderable_id . 'cant calc charge.');
                continue;
            }

            if ($pt['sum'] == $ptNow['sum']) {
                $this->line("{$order->orderId},{$pt['sum']},{$ptNow['sum']},TRUE");
                continue;
            }

            $this->line("{$order->orderId},{$pt['sum']},{$ptNow['sum']},FALSE");
        }
        exit();

        $users = \App\User::all();
        foreach ($users as $user) {
            $billAmount = \App\UserBill::where('user_id', $user->id)
                ->where('status', 0)
                ->sum('amount');
            $orders = \App\OutboundOrder::where('user_id', $user->id)
                ->where('state', 'uncharged')
                ->get();
            $bulkOrders = \App\BulkOutboundOrder::where('user_id', $user->id)
                ->where('state', 'uncharged')
                ->get();
            $oweAmount = $user->balance - $billAmount;
            foreach ($orders as $order) {
                $charge = $order->price_table;
                if (!isset($charge['sum'])) {
                    $this->error('Order ' . $order->orderId . " cant get order amount");
                    continue;
                }
                $oweAmount -= $charge['sum'];
            }
            foreach ($bulkOrders as $order) {
                $charge = $order->price_table;
                if (!isset($charge['sum'])) {
                    $this->error('Bulk Order ' . $order->orderId . " cant get order amount");
                    continue;
                }
                $oweAmount -= $charge['sum'];
            }
            $this->line("{$user->id},{$user->credit},{$user->balance},{$oweAmount}");
        }
        exit();

        /*
        Order: B819092010090015
        DeliveryItemB819092010090015:87610->87808
        DeliveryBoxItemB819092010090015:87610->87808
        DeliveryBoxItemB819092010090015:87610->87808
        DeliveryBoxItemB819092010090015:87610->87808
        DeliveryBoxItemB819092010090015:87610->87808
        Order: B819092010090016
        DeliveryItemB819092010090016:87593->87791
        DeliveryBoxItemB819092010090016:87593->87791
        DeliveryBoxItemB819092010090016:87593->87791
        DeliveryBoxItemB819092010090016:87593->87791
        Order: B819092010090018
        DeliveryItemB819092010090018:87610->87808
        DeliveryBoxItemB819092010090018:87610->87808
        Order: B819092010090020
        DeliveryItemB819092010090020:87609->87807
        DeliveryBoxItemB819092010090020:87609->87807
        Order: B819092010090021
        DeliveryItemB819092010090021:87600->87798
        DeliveryBoxItemB819092010090021:87600->87798
        Order: B819092010090023
        DeliveryItemB819092010090023:87610->87808
        DeliveryBoxItemB819092010090023:87610->87808
        */
        $orders = \App\BulkOutboundOrder::whereIn('orderId', [
            'B819092010090015',
            'B819092010090024',
            'B819092010090023',
            'B819092010090022',
            'B819092010090021',
            'B819092010090020',
            'B819092010090019',
            'B819092010090018',
            'B819092010090017',
            'B819092010090016'
        ])->get();
        foreach ($orders as $order) {
            $this->line("Order: " . $order->orderId);

            foreach ($order->items as $item) {
                $commodity = \App\BulkCommodity::find($item->commodity_id);
                if ($commodity->state != 'enabled') {
                    $c = \App\BulkCommodity::withoutDisabled()
                        ->where('SKU', $commodity->SKU)
                        ->first();
                    $b = \App\BulkOutboundOrderDeliveryItem::find($item->id);
                    $b->commodity_id = $c->id;
                    $b->save();
                    $this->line("DeliveryItem" . $order->orderId . ":" . $commodity->id . "->" . $c->id);
                }
            }

            foreach ($order->boxes as $box) {
                foreach ($box->items as $item) {
                    $commodity = \App\BulkCommodity::find($item->commodity_id);
                    if ($commodity->state != 'enabled') {
                        $c = \App\BulkCommodity::withoutDisabled()
                            ->where('SKU', $commodity->SKU)
                            ->first();
                        $b = \App\BulkOutboundOrderDeliveryBoxItem::find($item->id);
                        $b->commodity_id = $c->id;
                        $b->save();
                        $this->line("DeliveryBoxItem" . $order->orderId . ":" . $commodity->id . "->" . $c->id);
                    }
                }
            }
        }
        exit();

        $orders = \App\BulkOutboundOrder::whereIn('warehouse_id', [1, 2])
            ->where('user_id', 81473)
            ->where('created_at', '>=', '2020-09-01 00:00:00')
            ->where('created_at', '<', '2020-10-01 00:00:00')
            ->get();
        foreach ($orders as $order) {
            $this->line("{$order->id},{$order->orderId},{$order->warehouse_id},{$order->type},{$order->trackings()},{$order->skus()}");
        }
        exit();

        $audits = \App\Audit::where('old_values', 'like', '%last_logged_at%')->get();
        foreach ($audits as $audit) {
            $this->line("{$audit->auditable_id},{$audit->new_values}");
        }
        exit();

        $orders = BulkOutboundOrder::whereNotNull('sales_order_meta')->get();
        foreach ($orders as $order) {
            $orderMeta = json_decode($order->sales_order_meta, true);

            foreach ($orderMeta['smallParcelShipments'] as $key => $pracel) {
                foreach ($order->boxes as $box) {
                    $items = [];
                    foreach ($box->items as $item) {
                        $items[] = [
                            'partNumber' => $item->commodity->SKU,
                            'quantity' => $item->count,
                        ];
                    }
                    $orderMeta['smallParcelShipments'][$key]['items'] = $items;
                }
            }

            $order->sales_order_meta = json_encode($orderMeta);
            $order->save();
        }
        exit();
        $authData = [
            'client_id' => 't4exJvVaWCss1lJyRQF-vQ',
            'client_secret' => 'EHFrCiuIWR4pVk7OQusrVZwfBClCHC2xjtgj343Dr5PFtdttVNr8gZcDPFes8G9Ai8v3OoF2LnBRjxeXz4yQoA',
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

    public function getOrderId()
    {
    }
}
