<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class StorageTableRenameTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        //储位相关表改名
        Schema::rename('bulk_storage_box_maps', 'inbound_order_warehouse_storage_box_maps');
        Schema::rename('recommend_warehouses_storage', 'warehouse_stocktake_recommend_storage_logs');
        Schema::rename('storage_histories', 'warehouse_storage_histories');
        Schema::rename('warehouse_putaway_commodity_batches', 'putaway_warehouse_commodity_batches');
        Schema::rename('warehouse_putaway_storage_batches', 'putaway_warehouse_storage_batches');
        Schema::rename('warehouses_storage_box_commodities', 'warehouse_storage_box_commodities');
        Schema::rename('warehouses_storage_boxes', 'warehouse_storage_boxes');
        Schema::rename('warehouses_storages', 'warehouse_storages');
        Schema::rename('warehouse_inventory_log_histories', 'warehouse_inventory_log_history_2023');

        //出库单相关表改名
        /*Schema::rename('batch_outbound_orders', 'outbound_order_picking_batches');
        Schema::rename('bulk_outbound_order_deliveries', 'outbound_order_deliveries');
        Schema::rename('bulk_outbound_order_delivery_box_items', 'outbound_order_delivery_box_items');
        Schema::rename('bulk_outbound_order_delivery_boxes', 'outbound_order_delivery_boxes');
        Schema::rename('bulk_outbound_order_delivery_item_new_barcodes', 'outbound_order_delivery_items_new_barcodes');
        Schema::rename('bulk_outbound_order_delivery_items', 'outbound_order_delivery_items');
        Schema::rename('bulk_outbound_order_delivery_temp_boxes', 'outbound_order_delivery_temp_boxes');
        Schema::rename('bulk_outbound_order_delivery_temp_items', 'outbound_order_delivery_temp_items');
        Schema::rename('order_logistics', 'outbound_order_logistics');*/
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
