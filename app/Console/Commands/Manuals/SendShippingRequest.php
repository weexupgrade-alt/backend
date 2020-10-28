<?php

namespace App\Console\Commands\Manuals;

use App\Audit;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\OrderItem;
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
        $statements = \App\UserBill::where('status', 0)->get();
        $res = [];
        foreach($statements as $statement) {
            if (!isset($res[$statement->user_id])){
                $res[$statement->user_id] = 0;
            }
            $res[$statement->user_id] += $statement->amount;
        }
        foreach($res as $userId=>$amount){
            $this->line("{$userId},{$amount}");
        }
        exit();

        $audits = \App\Audit::where('old_values', 'like', '%last_logged_at%')->get();
        foreach ($audits as $audit) {
            $this->line("{$audit->auditable_id},{$audit->new_values}");
        }
        exit();

        $statements = \App\UserStatement::where('created_at', '>=', '2020-08-28 00:00:00')
            ->where('created_at', '<', '2020-10-28 00:00:00')
            ->where('out', '>', 0)
            ->whereHas('order', function($q){
                $q->where('shipping_channel_key', 'like', 'UPS%');
            })
            ->get();
        $res = [];
        foreach($statements as $statement) {
            if (!$statement->order_id || !starts_with($statement->order_id, 'O')) {
                $this->line('skip..1');
                continue;
            }

            $order = \App\OutboundOrder::where('orderId', $statement->order_id)->first();
            if (!$order || !starts_with($order->shipping_channel_key, 'UPS')) {
                $this->line('skip..2');
                continue;
            }

            if (!isset($res[$order->user_id])){
                $res[$order->user_id] = 0;
            }
            $res[$order->user_id] += $statement->out;
        }

        foreach($res as $userId => $out) {
            $this->line($userId .','. $out);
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
