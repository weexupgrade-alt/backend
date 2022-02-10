<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\CommodityWarehouse;
use App\OutboundOrder;
use Helper;

class MatchBulkOutboundOrderWatermark extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'match:bulk-outbound-order-watermark
                            {--skip=0} {--limit=0} {--save=1} {--userid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复大宗订单已确认后未打上水印';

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
        Helper::writeLog('bulk_outbound_orders_watermark', 'started........');

        // TODO 2022-02-10 过渡阶段，历史订单中还在使用wayfair/homedepot/overstock作为订单类型
        $types = array_merge([
            \App\BulkOutboundOrder::SOURCE_WAYFAIR,
            \App\BulkOutboundOrder::SOURCE_HOMEDEPOT,
            \App\BulkOutboundOrder::SOURCE_OVERSTOCK,
        ], [
            \App\BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            \App\BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);

        $query = \App\BulkOutboundOrder::whereIn('type', $types)
            ->where('state', 'waiting_for_ship');
        // ->whereHas('boxes', function ($query) {
        //     return $query->where('label_image_url', 'like', '%label-image-of-%');
        // });

        if ($this->option('userid') != 0) {
            $query = $query->where('user_id', $this->option('userid'));
        }

        if ($this->option('skip') != 0) {
            $query = $query->skip($this->option('skip'));
        }

        if ($this->option('limit') != 0) {
            $query = $query->take($this->option('limit'));
        }

        $orders = $query->get();
        foreach ($orders as $order) {
            try {
                Helper::writeLog('bulk_outbound_orders_watermark', $order->orderId . ',' . $order->warehouse_id);
                $order->markBarcodesToPDF();
            } catch (\Exception $ex) {
                Helper::writeLog('bulk_outbound_orders_watermark', $ex->getTraceAsString());
            }
        }
    }
}
