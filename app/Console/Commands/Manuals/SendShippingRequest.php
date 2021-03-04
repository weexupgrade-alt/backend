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
        exit();
        $storages = [
            1,
            41,
            264,
            337,
            537,
            530,
            822,
            4454,
            4456,
            4457,
            4458,
            4459,
            4460,
            4463,
            4470,
            4473,
            4475,
            4489,
            4490,
            4496,
            4500,
            4445,
            4501,
            4446,
            4447,
            4448,
            4450,
            4451,
            4444,
            4452,
            4453,
            4464,
            4485,
            4487,
            4488,
            4491,
            4493,
            4494,
            4495,
            4497,
            4499,
            4462,
            4507,
            4515,
            4517,
            4520,
            4522,
            4508,
            4523,
            4524,
            4528,
            4509,
            4530,
            4510,
            4533,
            4513,
            4534,
            4539,
            4540,
            4514,
            4546,
            4547,
            4550,
            4551,
            4555,
            4557,
            4560,
            4561,
            4563,
            4541,
            4564,
            4565,
            4527,
            4529,
            4532,
            4535,
            4566,
            4567,
            4536,
            4538,
            4554,
            4558,
            4559,
            4504,
            5,
            17,
            517,
            4449,
            4455,
            4506,
            4512,
            4562,
            4474,
            4480,
            4556,
            4502,
            4549,
            4443,
            4461,
            4467,
            4503,
            4469,
            4552,
            4553,
            4525,
            4465,
            4543,
            4542,
            4505,
            4526,
            4537,
            4479,
            4481,
            4482,
            4483,
            4476,
            4477,
            4498,
            4544,
            4472,
            4471,
            4516,
            4518,
            4545,
            4548,
            4466,
            4468,
            4521,
            4519,
            4486,
            4492,
            4511,
            4531,
            4478,
            4484,
        ];
        foreach ($storages as $storage) {
            $s = \App\BulkStorageHistory::find($storage);
            // $this->line($s->released_at . ', ' . $s->user_id);
            if ($s->user_id == 81678) {
                $s->released_at = $s->last_paid_at;
                $s->save();
            }
        }
        exit();
        $bills = \App\UserBill::where('user_id', 81678)->where('created_at', '>=', '2021-03-03 08:00:00')
            ->where('created_at', '<=', '2021-03-03 08:00:10')
            ->get();
        foreach ($bills as $bill) {
            $bill->delete();
        }
        exit();
        $miss = [
            4445,
            4446,
            4447,
            4448,
            4450,
            4451,
            4452,
            4453,
            4454,
            4456,
            4457,
            4458,
            4459,
            4460,
            4463,
            4470,
            4473,
            4475,
            4489,
            4490,
            4496,
            4500,
            4501,
            4444,
            4507,
            4508,
            4509,
            4510,
            4513,
            4514,
            4515,
            4517,
            4520,
            4522,
            4523,
            4524,
            4528,
            4530,
            4533,
            4534,
            4539,
            4540,
            4546,
            4547,
            4550,
            4551,
            4555,
            4557,
            4560,
            4561,
            4563,
            4564,
            4565,
            4566,
            4567,
            4449,
            4455,
            4502,
            4506,
            4512,
            4549,
            4562,
            4474,
            4469,
            4552,
        ];
        foreach ($miss as $id) {
            $s = \App\BulkStorageHistory::find($id);
            $s->released_at = Carbon::now();
            $s->save();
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
