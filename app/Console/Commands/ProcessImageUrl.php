<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\Manifest;
use App\ModelLog;
use App\OutboundOrder;
use App\ReturnOrder;
use Illuminate\Console\Command;

class ProcessImageUrl extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'process:image-url';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '处理图片url';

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

        //update bulk_outbound_order_deliveries set packing_slip_url = replace(packing_slip_url,'http://cdn-assets.zipto.cn/','');

        // update bulk_outbound_order_deliveries set packing_slip_url = replace(packing_slip_url,'http://cdn-assets.iannil.net/','');

        //update bulk_outbound_order_deliveries set bill_of_landing = replace(bill_of_landing,'http://cdn-assets.iannil.net/','');

        // update bulk_outbound_order_delivery_boxes  set label_image_url = replace(label_image_url,'http://cdn-assets.zipto.cn/','');

        // update bulk_outbound_order_delivery_boxes  set label_image_url = replace(label_image_url,'http://cdn-assets.iannil.net/','');
        // update bulk_outbound_order_delivery_boxes  set label_image_url = replace(label_image_url,'https://cdn-assets.iannil.net/','');


        // update outbound_orders set label_image_url =  replace(label_image_url,'http://cdn-assets.zipto.cn/','');


        $bulkDevliveries =  BulkOutboundOrderDelivery::whereNotNull('packing_slip_url')->orWhereNotNull('bill_of_landing')->orderBy('id', 'desc')->get();
        foreach($bulkDevliveries AS $val) {
            if ($val->packing_slip_url) {
                $val->packing_slip_url = str_replace(['http://cdn-assets.zipto.cn/', 'http://cdn-assets.iannil.net/'], ['', ''], $val->getRawOriginal('packing_slip_url'));
            }

            if ($val->bill_of_landing) {
                $val->bill_of_landing = str_replace(['http://cdn-assets.zipto.cn/', 'http://cdn-assets.iannil.net/'], ['', ''], $val->getRawOriginal('bill_of_landing'));
            }
            $val->save();
        }

        $bulkDevliveriyBoxes = BulkOutboundOrderDeliveryBox::whereNotNull('label_image_url')->orderBy('id', 'desc')->get();
        foreach($bulkDevliveriyBoxes AS $box) {
            if($box->delivery->order) {
                $box->label_image_url = str_replace(['http://cdn-assets.zipto.cn/', 'http://cdn-assets.iannil.net/'], ['', ''], $box->getRawOriginal('label_image_url'));
                $box->save();
            }
        }


        $outBoundOrders  =  OutboundOrder::whereNotNull('label_image_url')->orderBy('id', 'desc')->get();
        foreach ($outBoundOrders AS $order) {
            $order->label_image_url = str_replace(['http://cdn-assets.zipto.cn/', 'http://cdn-assets.iannil.net/'], ['', ''], $order->getRawOriginal('label_image_url'));
            $order->save();
        }


        $manifest  = Manifest::whereNotNull('domestic_url')->orWhereNotNull('international_url')->orderBy('id', 'desc')->get();
        foreach($manifest AS $val) {
            if ($val->domestic_url) {
                $val->domestic_url = str_replace(['http://cdn-assets.zipto.cn/', 'http://cdn-assets.iannil.net/', 'https://webreport.dhlglobalmail.com/'], ['', '', ''], $val->getRawOriginal('domestic_url'));
            }

            if ($val->international_url) {
                $val->international_url = str_replace(['http://cdn-assets.zipto.cn/', 'http://cdn-assets.iannil.net/', 'https://webreport.dhlglobalmail.com/'], ['', '', ''], $val->getRawOriginal('international_url'));
            }
            $val->save();
        }

        $returnOrders  =  ReturnOrder::whereNotNull('label_image_url')->orderBy('id', 'desc')->get();
        foreach ($returnOrders AS $order) {
            $order->label_image_url = str_replace(['http://cdn-assets.zipto.cn/', 'http://cdn-assets.iannil.net/'], ['', ''], $order->getRawOriginal('label_image_url'));
            $order->save();
        }
    }
}
