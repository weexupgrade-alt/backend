<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkStorageBox;
use App\OutboundOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use League\Csv\Reader;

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
        $ziptoExpPlus = [
            1794937,
            1749378,
            1745197,
            1741909,
            1129640,
            1127501,
            1125236,
            1125234,
            1125227,
            1125224,
            1125213,
            1079234,
            1079229,
            1076221,
            1076219,
            1069567,
            861197,
            847864,
            847863,
            813350,
            813167,
            813038,
            589397,
            503588,
            502562,
            497940,
            497170,
            471359,
            395520,
            385336,
            383794,
            382387,
            359911,
            336077,
            335315,
            333844,
            311761,
            299564,
            299290,
            195586,
            138918,
            1646518,
            1644475,
            1644426,
            1656988,
            1656945,
            1656770,
            1656758,
            1656667,
            1656331,
        ];
        $ziptoExp = [
            1571302,
            1510973,
            1488258,
            1381760,
            1154314,
            1139451,
            1139447,
            1139445,
            1137625,
            1137623,
            1129644,
            1129642,
        ];
        $uspsFc = [
            1649872,
            1649835,
            1390230,
            1390227,
            1378193,
            1377711,
            1368111,
            1262481,
        ];

        foreach($ziptoExpPlus as $id) {
            $order = \App\OutboundOrder::find($id);
            $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
            $order->save();
            // charge
        }
        foreach($ziptoExp as $id) {
            $order = \App\OutboundOrder::find($id);
            $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
            $order->save();
            // charge
        }
        foreach($uspsFc as $id) {
            $order = \App\OutboundOrder::find($id);
            $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
            $order->save();
            // charge
        }

        exit();

        $orders = \App\OutboundOrder::query()
            ->orderBy('charged_failed_at', 'desc')
            ->orderBy('id', 'desc')
            ->where('state', OutboundOrder::STATE_UNCHARGED)
            ->get();
        foreach ($orders as $order) {
            if (!$order->charged_failed_at) {
                try {
                    $order->charge();
                } catch (\Exception $ex) {
                    $order->charged_error = $ex->getMessage();
                }
            }
            $this->line($order->id . ',' . $order->orderId . ',' . $order->shipping_channel_key . ',' . $order->user_id . ',' . $order->charged_error . ',' . $order->state . ',' . $order->created_at . ',' . $order->warehouse_id);
        }
        exit();

        $user = [
            'user_id' => 81197,
            'started_at' => '2021-03-03 00:00:00',
            'freeTrays' => 42, // 42个卡板以内不收费
            'volumePerTray' => 2, // 每个卡板放2立方米货物
        ];

        $commodities = \App\Commodity::query()->withoutDisabled()->where('user_id', $user['user_id'])->get();
        $warehouses = \App\Warehouse::all();
        $containerIdMap = [];

        foreach ($commodities as $commodity) {
            foreach ($warehouses as $warehouse) {
                if (!isset($containerIdMap[$warehouse->id])) {
                    $containerIdMap[$warehouse->id] = 0;
                }
                $count = $commodity->totalCountByWarehouse($warehouse->id);
                $containerIdMap[$warehouse->id] += $commodity->volume('m') * $count;
                if ($count>0){
                $this->line(json_encode([
                    'commodity_id' => $commodity->id,
                    'volumes' => round($commodity->volume('m'), 2),
                    'count' => $count,
                    'warehouse_id' => $warehouse->id,
                    'calc' => round(($commodity->volume('m') * $count), 2),
                ]));
            }
            }
        }

        foreach ($containerIdMap as $warehouseId => $volumes) {
            $calcTrays = floor($volumes / $user['volumePerTray']) - $user['freeTrays'];

            if ($calcTrays <= 0) {
                continue;
            }

            $this->line(json_encode([
                'warehouse_id' => $warehouseId,
                'volumes' => $volumes,
                'calc_trays' => $calcTrays,
            ]));
        }
        exit();
        // TRK1370 CA1
        $storage = \App\BulkWarehouseStorage::where('user_id', 81971)->where('id', 6268)->first();
        foreach ($storage->storageBoxes as $box) {
            foreach ($box->items as $item) {
                $item->mounted_count = 0;
                $item->save();
                $item->delete();
            }
            $box->tryRelease();
        }
        $storage->tryRelease();
        exit();

        $storages = \App\BulkStorageHistory::whereNull('released_at')->whereNull('last_paid_at')->get();
        foreach ($storages as $storage) {
            if ($storage->created_at != $storage->held_at) {
                // $this->line($storage->id . ', ' . $storage->created_at . ', ' . $storage->held_at);
                $storage->held_at = $storage->created_at->startOfHour();
                $storage->next_paid_at = $storage->held_at->addDays(\App\BulkStorageHistory::FREE_DAYS);
                $storage->save();
            }
        }

        exit();
        $data = file_get_contents(storage_path('label-image-of-40871-O800502103110173.jpg'));
        $key = 'label-image-of-' . rand(1000, 9999) . '-O800502103110173';
        $res = \App\Helper::uploadBase64Image(base64_encode($data), $key);
        $this->line(json_encode($res));
        exit();

        $orders = \App\BulkOutboundOrder::where('user_id', 81473)
            ->where('type', 'wayfair')
            ->where('created_at', '>=', '2021-02-01 00:00:00')
            ->where('created_at', '<', '2021-03-01 00:00:00')
            ->get();
        foreach ($orders as $order) {
            $this->line($order->id . ',' . $order->orderId . ',' . $order->user_id . ',' . $order->type . ',' . $order->skus() . ',' . $order->trackings() . ',' . $order->state . ',' . $order->created_at . ',' . $order->warehouse_id);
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
