<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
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

    public function checkExtraPrice($order)
    {
        $priceList = [];

        $weight = (new \App\WeightConverter($order->itemsWeight(), 'g'))->getWeightInUnit('lb');

        $length =  \App\DimensionWithUnit::dimensionInUnit($order->length, 'cm');
        $width =  \App\DimensionWithUnit::dimensionInUnit($order->width, 'cm');
        $height =  \App\DimensionWithUnit::dimensionInUnit($order->height, 'cm');

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlength2 = $calcLength > 267 && $calcLength <= 330;
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 90 : 0;

        $calcWeight = max($weight, $overlengthWeight);
        $overWeight = $calcWeight > 50;

        if ($overlength) {
            $priceList[] = [
                'price' => 105,
                'fired' => '330-419',
            ];
        } else {
            $priceList[] = [
                'price' => 0,
                'fired' => '330-419',
            ];
        }

        if ($lengthArr[0] > 243) {
            $priceList[] = [
                'price' => 105,
                'fired' => '243',
            ];
        } else {
            $priceList[] = [
                'price' => 0,
                'fired' => '243',
            ];
        }

        if ($overlength2) {
            $priceList[] = [
                'price' => 13,
                'fired' => '267-330',
            ];
        } else {
            $priceList[] = [
                'price' => 0,
                'fired' => '267-330',
            ];
        }

        if ($lengthArr[0] > 121 || $lengthArr[1] > 76) {
            $priceList[] = [
                'price' => 13,
                'fired' => '121|76',
            ];
        } else {
            $priceList[] = [
                'price' => 0,
                'fired' => '121|76',
            ];
        }

        if ($overWeight) {
            $priceList[] = [
                'price' => 16.5,
                'fired' => '50',
            ];
        } else {
            $priceList[] = [
                'price' => 0,
                'fired' => '50',
            ];
        }

        return [
            'price_list' => $priceList,
            'weight' => $weight,
            'calc_weight' => $calcWeight,
            'length' => $length,
            'width' => $width,
            'height' => $height,
            'calc_length' => $calcLength,
        ];
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $orders = \App\OutboundOrder::where('created_at', '>=', '2021-02-01 00:00:00')
            ->whereIn('shipping_channel_key', ['FedEx', 'UPS_Grd'])
            ->where('state', \App\OutboundOrder::STATE_FINISHED)
            ->get();
        // 判断订单是否有收过比13刀更多的附加费
        foreach ($orders as $order) {
            $checked = $this->checkExtraPrice($order);
            $priceres = '';
            foreach ($checked['price_list'] as $price) {
                $priceres .= ',' . $price['price'];
            }
            $this->line($order->orderId . ',' . $order->id . ',' . $checked['length'] . ',' . $checked['width'] . ',' . $checked['height'] . ',' . $checked['weight'] . ',' . $checked['calc_weight'] . ',' . $checked['calc_length'] . $priceres);
        }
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
}
