<?php

namespace App\Console\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\InventoryLog;
use App\OutboundOrder;
use App\Services\Sales\WalmartService;
use App\Services\Sales\WayfairService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use League\Csv\Reader;
use App\Exceptions\LogicException;
use Exception;

class Handle82793BulkOrderOut extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'handle:82793:bulk-order-outbound';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动给82793创建大宗出库单';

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
        ini_set('memory_limit', '8G');

        // 批量确认发货并扣费
        // $orders = \App\BulkOutboundOrder::where('user_id', 82793)
        // ->where('warehouse_id', 2)
        // ->where('state', 'waiting_for_ship')
        // ->get();

        // foreach ($orders as $order) {
        //     \App\Services\Lock\SimpleRoughLock::banByLock(\App\Services\Lock\SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);
        //     try {
        //         $order->charge();
        //     } catch (\Exception $e) {
        //         if ($order->canRunEvent('deduce_failed')) {
        //             $order->runEvent('deduce_failed');
        //         }

        //         $this->error($e->getMessage());
        //     }
        // }

        $outboundOrderInfos = [];

        foreach ($outboundOrderInfos as $orderinfo) {
            try {
                $this->line(json_encode($orderinfo));
                \DB::transaction(function () use ($orderinfo) {
                    $label = "https://cdn-assets.iannil.net/20220925-82793-default-label.pdf";
                    $warehousecode = "PC Richards";
                    $addressData = [
                        "company_name" => "PC Richards",
                        "street1" => "150 Price Parkway",
                        "street2" => null,
                        "country" => "US",
                        "state" => "NY",
                        "city" => "Farmingdale",
                        "postal_code" => "11735"
                    ];

                    $tracking = $orderinfo["tracking"] ?? $orderinfo[0]["tracking"];
                    $loadno = $orderinfo["load_no"] ?? $orderinfo[0]["load_no"];
                    $boxes = $orderinfo["boxes"] ?? $orderinfo;

                    $deliveryBox = \App\BulkOutboundOrderDeliveryBox::where("tracking_no", $tracking)->first();
                    if ($deliveryBox) {
                        $this->line($tracking . ' 已存在，跳过创建...');
                        return;
                    }

                    $order = new \App\BulkOutboundOrder();
                    $order->is_transport = false;
                    $order->warehouse_id = 2;
                    $order->user_id = 82793;
                    $order->type = "transfer";
                    // 1个托盘，用于计算自提费
                    $order->meta = ["tray_count" => 1];
                    $order->save();

                    $order = \App\BulkOutboundOrder::find($order->id);
                    $order->state = "waiting_for_ship";
                    $order->save();

                    $delivery = new \App\BulkOutboundOrderDelivery([
                        "sub_box_type" => false,
                        "shipping_channel_key" => 'truck',
                        "warehouse_code" => $warehousecode,
                        "third_part_order_id" => $loadno,
                        "reference_1" => $loadno,
                        // 自提
                        "custom_channel" => 1,
                    ]);

                    $order->deliveries()->save($delivery);
                    $deliveryAddress = new \App\OrderAddress($addressData);
                    $delivery->shipTo()->save($deliveryAddress);

                    foreach ($boxes as $box) {
                        $newBox = new \App\BulkOutboundOrderDeliveryBox();
                        $newBox->type = 'box';
                        $newBox->tracking_no = $box['tracking'];
                        $newBox->label_image_url = $label;
                        $delivery->boxes()->save($newBox);

                        $commodity = \App\BulkCommodity::query()
                            ->withoutDisabled()
                            ->where("SKU", $box["sku"])
                            ->where('user_id', 82793)
                            ->first();

                        if (!$commodity) {
                            throw new Exception("SKU not found..." . json_encode($box));
                        }

                        $deliveryItem = new \App\BulkOutboundOrderDeliveryItem([
                            'commodity_id' => $commodity->id,
                            'count' => $box['qty'],
                        ]);
                        $delivery->items()->save($deliveryItem);

                        $boxItem = new \App\BulkOutboundOrderDeliveryBoxItem();
                        $boxItem->commodity_id = $commodity->id;
                        $boxItem->count = $box['qty'];
                        $newBox->items()->save($boxItem);
                    }
                });
            } catch (\Exception $exception) {
                $this->error($exception->getTraceAsString());
            }
        }
    }
}
