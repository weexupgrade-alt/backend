<?php

namespace App\Console\Commands\MainSplit;

use App\Models\DeletedBak;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Splite4 extends Command
{
    protected $signature = 'splite:4-insert_grey';

    protected $description = '把其他表数据复制到Grey';

    private function deal($item)
    {
        $insert_data = [];
        $values = json_decode($item['data'], true);
        foreach ($values as $key => $value) {

            if ($value == "N/A") {
                $value = 0;
            }
            if (is_array($values[$key])) {
                $insert_data[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
            } else {
                $insert_data[$key] = $value;
            }
        }

        unset($insert_data['laravel_through_key']);

        if ($item['table_name'] == 'reservations') {
            unset($insert_data['reservable']);
        }
        if ($item['table_name'] == 'warehouse_handle_items') {
            unset($insert_data['handleable']);
        }
        if ($item['table_name'] == 'bulk_outbound_order_delivery_boxes') {
            unset($insert_data['itemIds']);
            unset($insert_data['items']);
            unset($insert_data['commodity']);
            unset($insert_data['delivery']);
        }
        if ($item['table_name'] == 'bulk_outbound_orders') {
            unset($insert_data['actions']);
            unset($insert_data['deliveries']);
            unset($insert_data['boxes']);
            unset($insert_data['items']);
        }
        if ($item['table_name'] == 'bulk_outbound_order_deliveries') {
            unset($insert_data['unfit_custom_channel_barcodes']);
            unset($insert_data['items']);
            unset($insert_data['boxes']);
            unset($insert_data['ship_to']);
        }
        if ($item['table_name'] == 'bulk_outbound_order_delivery_items') {
            unset($insert_data['declareEnglishName']);
            unset($insert_data['declareChineseName']);
            unset($insert_data['SKU']);
            unset($insert_data['declareValue']);
            unset($insert_data['weight']);
            unset($insert_data['length']);
            unset($insert_data['width']);
            unset($insert_data['height']);
            unset($insert_data['key']);
            unset($insert_data['commodity']);
        }
        if ($item['table_name'] == 'bulk_outbound_order_delivery_box_items') {
            unset($insert_data['commodity']);
            unset($insert_data['declareEnglishName']);
            unset($insert_data['declareChineseName']);
        }

        if ($item['table_name'] == 'return_plan_entry_errors') {
            $files = ['id', 'entry_id', 'user_id', 'state', 'barcode', 'count', 'created_at', 'updated_at', 'new_barcode', 'images', 'tracking', 'deleted_at'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
            if (!isset($insert_data['barcode']) ||  $insert_data['barcode'] == null){
                $insert_data['barcode'] = "";
            }
            if (!isset($insert_data['count']) ||  $insert_data['count'] == null){
                $insert_data['count'] = 0;
            }
        }
        if ($item['table_name'] == 'return_plan_entry_boxes') {
            $files = ['id', 'boxId', 'entry_id', 'created_at', 'updated_at', 'trackingNumber', 'state', 'container_id', 'price_table'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
        }
        if ($item['table_name'] == 'return_plan_entries') {
            $files = ['id', 'entryId', 'selfDelivery', 'weight', 'delivery', 'state', 'sender', 'address', 'zipCode', 'contact', 'remark', 'questionRemark', 'boxes_count', 'deleted_at', 'user_id', 'created_at', 'updated_at', 'is_truck', 'cant_sold_barcodes', 'ws_storage_index', 'is_check_repair', 'price_table', 'is_inbound_first', 'warehouse_id', 'scan_order_at'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
        }
        if ($item['table_name'] == 'bulk_warehouse_entries') {
            $files = ['id', 'entryId', 'trackingNumber', 'selfDelivery', 'weight', 'delivery', 'state', 'sender', 'address', 'zipCode', 'contact', 'remark', 'questionRemark', 'boxes_count', 'deleted_at', 'user_id', 'created_at', 'updated_at', 'count_status', 'state_table', 'warehouse_id', 'is_truck', 'is_transport', 'commercial_invoice_url', 'packing_list_url', 'customs_file_url', 'entry_type', 'is_official_shipper', 'has_live_unloading_charge', 'container_standard'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
        }

        if ($item['table_name'] == 'bulk_warehouse_entry_box_items') {
            $files = ['id', 'count', 'commodity_id', 'box_id', 'mounted_count', 'state', 'created_at', 'updated_at', 'real_count'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
                unset($insert_data['real_count']) ; //两边表有差异
            }
        }
        if ($item['table_name'] == 'inventory_logs') {
            $files = ['id', 'addQuantity', 'deduceQuantity', 'beforeQuantity', 'afterQuantity', 'containerId', 'commodityId', 'storage_area', 'changeMethod', 'remark', 'created_at', 'updated_at', 'total_quantity', 'warehouse_id', 'user_id'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
            if (!isset($insert_data['changeMethod']) ||  $insert_data['changeMethod'] == null){
                $insert_data['changeMethod'] = '';
            }
        }
        if ($item['table_name'] == 'warehouse_entries') {
            $files = ['id', 'entryId', 'trackingNumber', 'selfDelivery', 'weight', 'delivery', 'state', 'sender', 'address', 'zipCode', 'contact', 'remark', 'questionRemark', 'user_id', 'created_at', 'updated_at', 'deleted_at', 'boxes_count', 'warehouse_id', 'commercial_invoice_url', 'packing_list_url', 'customs_file_url', 'entry_type', 'is_official_shipper', 'has_live_unloading_charge', 'container_standard'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
        }
        if ($item['table_name'] == 'order_items') {
            $files = ['id', 'count', 'orderable_id', 'orderable_type', 'commodity_id', 'state', 'meta', 'created_at', 'updated_at'];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
        }
        if ($item['table_name'] == 'outbound_orders') {
            $files = ['id', 'orderId', 'shipping_channel_key', 'tracking_no', 'ref_no', 'package_type', 'state', 'type', 'weight', 'remark', 'meta', 'user_id', 'batch_id', 'deleted_at', 'created_at', 'updated_at', 'label_fetched', 'label_response', 'actual_weight', 'actual_length', 'actual_width', 'actual_height', 'additional_charges', 'shipping_charge', 'shipping_charge_discount', 'service_charge', 'service_charge_rate', 'fule_charge', 'processing_charge', 'processing_charge_discount', 'packing_charge', 'label_image_url', 'price_table', 'cn22_form_url', 'dhl_packing_id', 'dhl_packing_request_id', 'dhl_packing_is_closeout', 'shop_name', 'scan_order_at', 'order_type', 'entry_id', 'sku_info', 'dimension_unit', 'is_package', 'package_id', 'erp_name', 'erp_order_id', 'warehouse_id', 'delivery_info', 'delivered_time', 'arrived_shipping_time', 'is_imported', 'osm_packing_is_closeout', 'charged_meta', 'charged_error', 'charged_failed_at', 'shipping_channel_meta', 'shopify_order_id',];
            foreach ($insert_data as $key => $value){
                if (!in_array($key,$files)){
                    unset($insert_data[$key]);
                }
            }
            $insert_data['label_image_url'] = substr($insert_data['label_image_url'],0,254);
        }
        if ($item['table_name'] == 'return_orders') {
            unset($insert_data['actions']);
            unset($insert_data['ship_from']);
            unset($insert_data['ship_To']);
            unset($insert_data['items']);
        }
        return $insert_data;
    }

    public function handle()
    {

        $tables = [
//            "bulk_outbound_orders",
            "bulk_outbound_order_deliveries",
            "bulk_outbound_order_delivery_boxes",
            "bulk_outbound_order_delivery_box_items",
//            "return_plan_entry_boxes"
        ];

        $id = 348019407630639103;

//        DeletedBak::where('table_name',"bulk_warehouse_entries")
//            ->chunkById(1000, function ($items) {
//                foreach ($items as $item) {
//
//                    $insert_data = $this->deal($item);
//                    $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
//                    if ($exist){
//                        var_dump("已经存在"); continue;
//                    }
//                    var_dump($item['id']);
//                    try {
//                        DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
//                    } catch (\Exception $e) {
//                        dd($e, $item, $insert_data);
//                    }
//                }
//            });
//
//        DeletedBak::where('table_name',"bulk_warehouse_entry_boxes")
//            ->chunkById(1000, function ($items) {
//                foreach ($items as $item) {
//
//                    $insert_data = $this->deal($item);
//                    $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
//                    if ($exist){
//                        var_dump("已经存在"); continue;
//                    }
//                    var_dump($item['id']);
//                    try {
//                        DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
//                    } catch (\Exception $e) {
//                        dd($e, $item, $insert_data);
//                    }
//                }
//            });

//        DeletedBak::where('table_name',"return_plan_entries")
//            ->chunkById(1000, function ($items) {
//                foreach ($items as $item) {
//
//                    $insert_data = $this->deal($item);
//                    $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
//                    if ($exist){
//                        var_dump("已经存在"); continue;
//                    }
//
//                    var_dump($item['id']);
//                    try {
//                        DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
//                    } catch (\Exception $e) {
//                        dd($e, $item, $insert_data);
//                    }
//                }
//            });
//        DeletedBak::where('table_name',"warehouse_entries")
//            ->chunkById(1000, function ($items) {
//                foreach ($items as $item) {
//
//                    $insert_data = $this->deal($item);
//                    $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
//                    if ($exist){
//                        var_dump("已经存在"); continue;
//                    }
//
//                    var_dump($item['id']);
//                    try {
//                        DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
//                    } catch (\Exception $e) {
//                        dd($e, $item, $insert_data);
//                    }
//                }
//            });

//        DeletedBak::where('table_name',"warehouse_entry_boxes")
//            ->chunkById(1000, function ($items) {
//                foreach ($items as $item) {
//
//                    $insert_data = $this->deal($item);
//                    $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
//                    if ($exist){
//                        var_dump("已经存在"); continue;
//                    }
//
//                    var_dump($item['id']);
//                    try {
//                        DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
//                    } catch (\Exception $e) {
//                        dd($e, $item, $insert_data);
//                    }
//                }
//            });

//        DeletedBak::where('table_name',"bulk_outbound_order_deliveries")
//            ->chunkById(1000, function ($items) {
//                foreach ($items as $item) {
//
//                    $insert_data = $this->deal($item);
//                    $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
//                    if ($exist){
//                        var_dump("已经存在 {$item['id']}"); continue;
//                    }
//                    var_dump($item['id']);
//                    try {
//                        DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
//                    } catch (\Exception $e) {
//                        dd($e, $item, $insert_data);
//                    }
//                }
//            });

        foreach ($tables as $table){
            DeletedBak::where("table_name", $table)->where('id',">",$id)
                ->chunkById(1000, function ($items) use ($table) {
                    foreach ($items as $item) {
                        var_dump($table,$item['id']);
                        $insert_data = $this->deal($item);
                        $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
                        if ($exist){
                            var_dump("已经存在"); continue;
                        }

                        var_dump($item['id']);
                        try {
                            DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
                        } catch (\Exception $e) {
                            dd($e, $item, $insert_data);
                        }
                    }
                });
        }

        DeletedBak::whereNotIn('table_name',$tables)->where('id',">",$id)
            ->chunkById(1000, function ($items) {
                foreach ($items as $item) {

                    if ($item['table_name'] == 'bulk_outbound_order_delivery_items' || $item['table_name'] == 'bulk_outbound_order_delivery_boxes'){
                        continue;
                    }

                    $insert_data = $this->deal($item);
                    $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
                    if ($exist){
                        var_dump("已经存在"); continue;
                    }

                    var_dump($item['id']);
                    try {
                        DB::connection("pg_grey")->table($item['table_name'])->insert($insert_data);
                    } catch (\Exception $e) {
                        dd($e, $item, $insert_data);
                    }
                }
            });
    }
}
