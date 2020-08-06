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
        $service = new WayfairService();
        // $this->line(json_encode($service->getOrders()));
        $this->line(json_encode($service->getLabel("CS256754024")));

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
