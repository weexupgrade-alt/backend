<?php

namespace App\Console\Commands\MainSplit;

use App\Models\DeletedBak;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Splite4 extends Command
{
    protected $signature = 'splite:4-insert_grey';

    protected $description = '把其他表数据复制到Grey';

    private $filed = [
        'reservations' => ['id', 'warehouse_id', 'location', 'note', 'entryId', 'start_at', 'end_at', 'is_bulk', 'deleted_at', 'created_at', 'updated_at', 'reservable_id', 'reservable_type'],
        'warehouse_handle_items' => ['id', 'handleable_type', 'handleable_id', 'warehouse_id', 'created_at', 'updated_at', 'permission'],
        'bulk_outbound_order_delivery_boxes' => ['id', 'delivery_id', 'state', 'meta', 'packing_material_id', 'weight', 'weight_unit', 'type', 'base_shipping_charge', 'tracking_no', 'label_image_url', 'created_at', 'updated_at', 'base_shipping_additional_charge'],
        'bulk_outbound_orders' => ['id', 'shipping_channel_key', 'orderId', 'ref_no', 'state', 'type', 'user_id', 'meta', 'price_table', 'deleted_at', 'created_at', 'updated_at', 'is_mws', 'shipment_id', 'auto_label', 'sort', 'speed_up_state', 'speed_up_time', 'state_table', 'addtion_price_table', 'warehouse_id', 'remark', 'sales_name', 'sales_order_id', 'sales_order_meta', 'charged_meta', 'charged_error', 'charged_failed_at', 'erp_name', 'erp_order_id', 'is_transport', 'transport_meta', 'bill_third_party_account', 'bill_third_party_postal_code'],
        'bulk_outbound_order_deliveries' => ['id', 'order_id', 'shipping_channel_key', 'warehouse_code', 'reference_1', 'reference_2', 'third_part_order_id', 'packing_slip_url', 'meta', 'created_at', 'updated_at', 'bill_of_landing', 'shipment_id', 'is_partnered', 'shipment_type', 'sub_box_type', 'ship_from'],
        'bulk_outbound_order_delivery_items' => ['id', 'delivery_id', 'count', 'commodity_id', 'new_barcode', 'created_at', 'updated_at',],
        'bulk_outbound_order_delivery_box_items' => ['id', 'commodity_id', 'box_id', 'count', 'created_at', 'updated_at'],
        'return_plan_entry_errors' => ['id', 'entry_id', 'user_id', 'state', 'barcode', 'count', 'created_at', 'updated_at', 'new_barcode', 'images', 'tracking', 'deleted_at'],
        'return_plan_entry_boxes' => ['id', 'boxId', 'entry_id', 'created_at', 'updated_at', 'trackingNumber', 'state', 'container_id', 'price_table'],
        'return_plan_entry_box_items' => ['id', 'count', 'commodity_id', 'box_id', 'mounted_count', 'state', 'created_at', 'updated_at',],
        'return_plan_entries' => ['id', 'entryId', 'selfDelivery', 'weight', 'delivery', 'state', 'sender', 'address', 'zipCode', 'contact', 'remark', 'questionRemark', 'boxes_count', 'deleted_at', 'user_id', 'created_at', 'updated_at', 'is_truck', 'cant_sold_barcodes', 'ws_storage_index', 'is_check_repair', 'price_table', 'is_inbound_first', 'warehouse_id', 'scan_order_at'],
        'bulk_warehouse_entries' => ['id', 'entryId', 'trackingNumber', 'selfDelivery', 'weight', 'delivery', 'state', 'sender', 'address', 'zipCode', 'contact', 'remark', 'questionRemark', 'boxes_count', 'deleted_at', 'user_id', 'created_at', 'updated_at', 'count_status', 'state_table', 'warehouse_id', 'is_truck', 'is_transport', 'commercial_invoice_url', 'packing_list_url', 'customs_file_url', 'entry_type', 'is_official_shipper', 'has_live_unloading_charge', 'container_standard'],
        'bulk_warehouse_entry_box_items' => ['id', 'count', 'commodity_id', 'box_id', 'mounted_count', 'state', 'created_at', 'updated_at', 'real_count'],
        'inventory_logs' => ['id', 'addQuantity', 'deduceQuantity', 'beforeQuantity', 'afterQuantity', 'containerId', 'commodityId', 'storage_area', 'changeMethod', 'remark', 'created_at', 'updated_at', 'total_quantity', 'warehouse_id', 'user_id'],
        'model_logs' => ['id', 'logable_id', 'logable_type', 'event', 'meta', 'created_at', 'updated_at', 'warehouse_id', 'change_method', 'add_quantity', 'deduce_quantity', 'before_quantity', 'after_quantity', 'commodity_id', 'commodity_name', 'commodity_barcode', 'container_id', 'container', 'order_id', 'order_no', 'entry_id', 'entry_no', 'user_id', 'order_type',],
        'warehouse_entries' => ['id', 'entryId', 'trackingNumber', 'selfDelivery', 'weight', 'delivery', 'state', 'sender', 'address', 'zipCode', 'contact', 'remark', 'questionRemark', 'user_id', 'created_at', 'updated_at', 'deleted_at', 'boxes_count', 'warehouse_id', 'commercial_invoice_url', 'packing_list_url', 'customs_file_url', 'entry_type', 'is_official_shipper', 'has_live_unloading_charge', 'container_standard'],
        'order_items' => ['id', 'count', 'orderable_id', 'orderable_type', 'commodity_id', 'state', 'meta', 'created_at', 'updated_at'],
        'outbound_orders' => ['id', 'orderId', 'shipping_channel_key', 'tracking_no', 'ref_no', 'package_type', 'state', 'type', 'weight', 'remark', 'meta', 'user_id', 'batch_id', 'deleted_at', 'created_at', 'updated_at', 'label_fetched', 'label_response', 'actual_weight', 'actual_length', 'actual_width', 'actual_height', 'additional_charges', 'shipping_charge', 'shipping_charge_discount', 'service_charge', 'service_charge_rate', 'fule_charge', 'processing_charge', 'processing_charge_discount', 'packing_charge', 'label_image_url', 'price_table', 'cn22_form_url', 'dhl_packing_id', 'dhl_packing_request_id', 'dhl_packing_is_closeout', 'shop_name', 'scan_order_at', 'order_type', 'entry_id', 'sku_info', 'dimension_unit', 'is_package', 'package_id', 'erp_name', 'erp_order_id', 'warehouse_id', 'delivery_info', 'delivered_time', 'arrived_shipping_time', 'is_imported', 'osm_packing_is_closeout', 'charged_meta', 'charged_error', 'charged_failed_at', 'shipping_channel_meta', 'shopify_order_id'],
        'return_orders' => ['id', 'orderId', 'price_table', 'label_image_url', 'tracking_no', 'label_fetched', 'state', 'shipping_channel_key', 'ref_no', 'package_type', 'remark', 'user_id', 'deleted_at', 'created_at', 'updated_at', 'dhl_packing_id', 'dhl_packing_request_id', 'dhl_packing_is_closeout', 'warehouse_id', 'source', 'extend_info',],
        'bulk_commodity_discard_records' => ['id', 'entry_id', 'user_id', 'barCode', 'container', 'tracking', 'number', 'created_at', 'updated_at', 'warehouse_id'],
        'account_charge_orders' => ['id', 'user_id', 'payment', 'pay_state', 'paid_at', 'amount', 'currency', 'exchange_rate', 'payment_id', 'meta', 'created_at', 'updated_at'],
        'order_addresses' => ['id', 'country', 'contact_name', 'phone', 'fax', 'email', 'company_name', 'street1', 'street2', 'street3', 'city', 'state', 'postal_code', 'orderable_id', 'orderable_type', 'created_at', 'updated_at'],
        'support_tickets' => ['id', 'sender_id', 'receiver_id', 'title', 'content', 'status', 'created_at', 'updated_at', 'images', 'user_id', 'ticket_id', 'catgory', 'subcatgory', 'order_number', 'tracking_number', 'serial_number', 'compensate_status', 'notice_status', 'compensate_time'],
        'user_arrearage_notices' => ['id', 'user_id', 'created_at', 'updated_at'],
        'bulk_warehouse_entry_boxes' => ['id', 'boxId', 'entry_id', 'created_at', 'updated_at', 'state', 'order_id'],
        'warehouse_entry_box_items' => ['id', 'count', 'commodity_id', 'box_id', 'state', 'created_at', 'updated_at', 'mounted_count', 'real_count', 'unqualified_count',],
        'warehouse_entry_boxes' => ['id', 'boxId', 'entry_id', 'created_at', 'updated_at', 'state'],
        'bulk_commodity_warehouses' => ['id', 'commodity_id', 'warehouse_id', 'storage_count', 'deleted_at', 'created_at', 'updated_at'],
        'commodity_warehouses' => ['id','commodity_id','warehouse_id','sorting_count','deleted_at','created_at','updated_at'],
        'bulk_commodities' => [ 'id', 'SKU', 'barCode', 'declareEnglishName', 'declareChineseName', 'description', 'declareValue', 'weight', 'width', 'height', 'length', 'platformSKU', 'hsCode', 'provenance', 'hasBattery', 'state', 'image', 'url', 'category_id', 'sorting_count', 'user_id', 'storage_count', 'deleted_at', 'created_at', 'updated_at', 'lower_than', 'return_scan', 'warehouse_id'],
        'commodity' => ['id', 'SKU', 'barCode', 'declareEnglishName', 'declareChineseName', 'description', 'declareValue', 'weight', 'width', 'height', 'length', 'platformSKU', 'hsCode', 'provenance', 'hasBattery', 'state', 'image', 'url', 'category_id', 'sorting_count', 'user_id', 'created_at', 'updated_at', 'deleted_at', 'lower_than', 'warehouse_id', 'shopify_id',]
    ];

    private function deal($item)
    {
        $insert_data = [];
        $values = json_decode($item['data'], true);
        foreach ($values as $key => $value) {

            if (is_array($values[$key])) {
                $insert_data[$key] = json_encode($value, JSON_UNESCAPED_UNICODE);
            } else {
                $insert_data[$key] = $value;
            }
        }

//        if ($item['table_name'] == 'inventory_logs') {
//            if (!isset($insert_data['changeMethod']) || $insert_data['changeMethod'] == null) {
//                $insert_data['changeMethod'] = '';
//            }
//        }
//
//        if ($item['table_name'] == 'outbound_orders') {
//            $insert_data['label_image_url'] = substr($insert_data['label_image_url'], 0, 254);
//        }

        //去掉无关属性
        foreach ($insert_data as $key => $value) {
            if (!in_array($key, $this->filed[$item['table_name']])) {
                unset($insert_data[$key]);
            }
        }
        return $insert_data;
    }

    public function handle()
    {

        $tables = [ //顺序有讲究
//            'users',
            'commodities',
            'bulk_commodities',
            'bulk_commodity_warehouses',
            'commodity_warehouses',
            'reservations',
            'order_addresses',
            'support_tickets',
            'user_arrearage_notices',
            'inventory_logs',
            'model_logs',
            'account_charge_orders',
            'bulk_commodity_discard_records',
            'order_items',
            'outbound_orders',
            'bulk_outbound_orders',
            'bulk_outbound_order_deliveries',
            'bulk_outbound_order_delivery_boxes',
            'bulk_outbound_order_delivery_box_items',
            'bulk_outbound_order_delivery_items',
            'bulk_warehouse_entries',
            'bulk_warehouse_entry_boxes',
            'bulk_warehouse_entry_box_items',
            'return_orders',
            'return_plan_entries',
            'return_plan_entry_boxes',
            'return_plan_entry_box_items',
            'return_plan_entry_errors',
            'warehouse_entries',
            'warehouse_entry_boxes',
            'warehouse_entry_box_items',
            'warehouse_handle_items',
        ];


        foreach ($tables as $table) {
            var_dump("开始运行 {$table} ");
            DeletedBak::where("table_name", $table)
                ->chunkById(1000, function ($items) use ($table) {
                    foreach ($items as $item) {
                        if (empty($item['data']) || $item['data'] == 'NULL' || $item['data'] == 'null'){
                            continue;
                        }
                        var_dump($table, $item['id']);
                        $insert_data = $this->deal($item);
                        if (isset($insert_data['id'])) {
//                            if ($item['table_name'] == 'commodity'){
//                                $item['table_name'] = 'commodities';
//                            }
                            $exist = DB::connection("pg_grey")->table($item['table_name'])->where(['id' => $insert_data['id']])->first();
                            if ($exist) {
                                var_dump("已经存在");
                                continue;
                            }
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
}
