<?php

namespace App\Console\Commands\Manuals;

use App\Audit;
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
        // 2 * $entry = \App\BulkWarehouseEntry::where('entryId', 'BA819092008220001')->first();
        // 2 * $cc = [];

        // 2 * foreach ($entry->boxes as $box) {
        // 2 *     foreach ($box->items as $item) {
        // 2 *         if (!isset($cc[$item->commodity_id])) {
        // 2 *             $cc[$item->commodity_id] = 0;
        // 2 *         }
        // 2 *         $cc[$item->commodity_id] += $item->count;
        // 2 *     }
        // 2 * }

        // 2 * $this->line(json_encode($cc));

        // 2 * 87798
        // 2 * {"87809":500,"87802":200,"87801":250,"87800":300,"87796":250,"87795":250,"87794":400,"87793":350,"87792":300,"87791":300,"87799":350,"87798":300,"87797":300,"87790":360,"87789":210,"87788":210,"87787":360,"87786":282}

        // 2 * $commodities = json_decode('{"87809":500,"87802":200,"87801":250,"87800":300,"87796":250,"87795":250,"87794":400,"87793":350,"87792":300,"87791":300,"87799":350,"87798":300,"87797":300,"87790":360,"87789":210,"87788":210,"87787":360,"87786":282}');
        $commodities = [
            '87802' => 562 - 2 * 200,
            '87800' => 867 - 2 * 300,
            '87796' => 729 - 2 * 250,
            '87795' => 736 - 2 * 250,
            '87793' => 1021 - 2 * 350,
            '87792' => 853 - 2 * 300,
            '87791' => 868 - 2 * 300,
            '87799' => 1021 - 2 * 350,
            '87797' => 843 - 2 * 300,
            '87789' => 574 - 2 * 210,
            '87788' => 595 - 2 * 210,
            '87787' => 991 - 2 * 360,
        ];
        foreach ($commodities as $commodityId => $count) {
            $storageItems = \App\BulkStorageBoxItem::where('commodity_id', $commodityId)->orderBy('created_at', 'desc')->get();
            $mountedSum = \App\BulkStorageBoxItem::where('commodity_id', $commodityId)->sum("mounted_count");

            foreach ($storageItems as $storageItem) {
                $this->line('storage item commodity id ' . $storageItem->commodity_id);
                $currentCount = $storageItem->mounted_count;
                $storageItem->mounted_count = 0;
                $storageItem->save();

                $mountedSum -= $currentCount;
                $warehouseCommodity = $storageItem->commodity->warehouses()
                    ->where('warehouse_id', 2)
                    ->first();
                $warehouseCommodity->storage_count -= $currentCount;
                $warehouseCommodity->save();

                $this->line($storageItem->commodity_id . ' left: ' . $mountedSum . ' / ' . $count);
                if ($count >= $mountedSum) {
                    $storageItem->box->tryRelease();
                    $storageItem->box->container->tryRelease();
                    if ($storageItem->mounted_count == 0) $storageItem->delete();
                    break;
                }
            }
        }

        exit();
        // 2 * OSM导入无法扣费的订单
        // 2 * $orders = OutboundOrder::where('user_id', 81672)
        // 2 *     ->whereIn('shipping_channel_key', ['ZIPTO_EXP_PLUS', 'ZIPTO_EXP'])
        // 2 *     ->where('state', 'uncharged')
        // 2 *     ->get();

        // 2 * foreach ($orders as $order) {
        // 2 *     if (!isset($order->price_table['sum'])) {
        // 2 *         if ($order->shipping_channel_key == 'ZIPTO_EXP_PLUS') {
        // 2 *             $order->shipping_channel_key = 'ZIPTO_EXP';
        // 2 *             $order->save();
        // 2 *         } else if ($order->shipping_channel_key == 'ZIPTO_EXP') {
        // 2 *             $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
        // 2 *             $order->save();
        // 2 *         }
        // 2 *     }
        // 2 *     $order->charge();
        // 2 * }

        // 2 * exit();
        // 2 * $service = new WalmartService();
        // 2 * $this->line(json_encode($service->getReleasedOrders()));

        $authData = [
            'client_id' => 't4exJvVaWCss1lJyRQF-vQ',
            'client_secret' => 'EHFrCiuIWR4pVk7OQusrVZwfBClCHC2xjtgj343Dr5PFtdttVNr8gZcDPFes8G9Ai8v3OoF2LnBRjxeXz4yQoA',
        ];
        $service = new WayfairService($authData['client_id'], $authData['client_secret']);
        $this->line(json_encode($service->getOrders()));
        // 2 * $this->line(json_encode($service->acceptOrder("CA270532548", "GROUND")));
        // 2 * $this->line(json_encode($service->getLabel("CA270532548")));

        // 2 * [2020-08-07 17:12:19] develop.INFO: [Wayfair] Request: {"query":"mutation acceptOrder($poNumber: String!, $shipSpeed: ShipSpeed!, $lineItems: [AcceptedLineItemInput!]!) {    purchaseOrders {        accept(          poNumber: $poNumber,          shipSpeed: $shipSpeed,          lineItems: $lineItems        ) {        id,        handle,        status,        submittedAt,        completedAt        }    }}","variables":{"poNumber":"CS256754024","shipSpeed":"GROUND","lineItems":[{"partNumber":"EISWAU1003AA2","quantity":"1","unitPrice":"27","estimatedShipDate":"2020-08-08 10:16:44.000000 -04:00"}]}}
        // 2 * [2020-08-07 17:13:05] develop.INFO: [Wayfair] Response: {"data":{"purchaseOrders":{"accept":{"id":"116058","handle":"BB29B36C-CD84-4284-8B2C-944E4583A175","status":"NEW","submittedAt":"2020-08-07 09:13:02.7900 +00:00","completedAt":null}}}}

        // 2 * $service = new WalmartService();
        // 2 * $this->line($service->getReleasedOrders());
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
