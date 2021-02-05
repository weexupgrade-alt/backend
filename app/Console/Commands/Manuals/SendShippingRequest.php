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

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $all = json_decode(file_get_contents(storage_path('manifests/all-manifest-1.json')), true);

        $failed = json_decode(file_get_contents(storage_path('manifests/failed-manifest-1.json')), true);
        $exists = json_decode(file_get_contents(storage_path('manifests/manifested.json')), true);

        $allPackageIds = $all['manifests'][0]['packageIds'];
        $i = 0;
        foreach ($allPackageIds as $packageId) {
            $i++;
            if (preg_match("/(.*?)R(\d+)/", $packageId, $match)) {
                $packingId = $match[1];
                $packingRequestId = 'R' . $match[2];

                $this->line($packingId . ',' . $packingRequestId);

                $order = \App\OutboundOrder::where('dhl_packing_id', $packingId)->where('dhl_packing_request_id', $packingRequestId)->first();
                if (in_array($packageId, $exists)) {
                    if ($order->dhl_packing_is_closeout == false) {
                        $this->line('[' . $i . ']dhl manifest exists and state is false, set to true');
                        $order->dhl_packing_is_closeout = true;
                        $order->save();
                    }
                } else {
                    if (in_array($packageId, $failed['failed'])) {
                        if ($order->dhl_packing_is_closeout == true) {
                            $this->line('[' . $i . ']dhl manifest failed and state is true, set to false');
                            $order->dhl_packing_is_closeout = false;
                            $order->save();
                        }
                    } else {
                        if ($order->dhl_packing_is_closeout == false) {
                            $this->line('[' . $i . ']dhl manifest submited and state is false, set to true');
                            $order->dhl_packing_is_closeout = true;
                            $order->save();
                        }
                    }
                }
            }
        }

        $manifestedUrls = [
            "http://cdn-assets.iannil.net/manifest/5fd1e9c5-c336-42fe-8d8d-0096376e23cf-532935610203232507051.pdf",
            "http://cdn-assets.iannil.net/manifest/57f75c18-328f-461a-ada8-5fa4c0f892ef-532935610204162207651.pdf",
            "http://cdn-assets.iannil.net/manifest/5217a224-c7a9-4b84-b877-30b3a8120232-42638596.pdf",
            "http://cdn-assets.iannil.net/manifest/61cdceb5-5d39-48b8-8271-f33bbd5ac3ca-532935610204231907451.pdf",
            "http://cdn-assets.iannil.net/manifest/0ee25c27-041a-4b50-b854-4d620129c7d1-45539604.pdf",
            "http://cdn-assets.iannil.net/manifest/f2a2c8d9-0ca4-429a-a1cd-5b00beb3bf53-532935610204232607651.pdf"
        ];
        foreach ($manifestedUrls as $url) {
            $this->line('save manifest ' . $url);
            $m = new \App\Manifest();
            $m->domestic_url = $url;
            $m->save();
        }
        exit();

        $order = BulkOutboundOrder::where('order_id', 'B816782101140004')->first();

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
}
