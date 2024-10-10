<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class CommodityCombineNewTableIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("set statement_timeout=0;");
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouse_inventory_logs_data_type_event_warehouse_id_index;");
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->index(['event', 'warehouse_id', 'change_method']);
        });
        DB::statement("DROP INDEX IF EXISTS public.v2_commodity_warehouses_data_type_warehouse_id_index;");

        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storage_box_commodities_data_type_source_id_box_i;");
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storage_box_commodities_data_type_storage_area_co;");
        Schema::table('v2_warehouses_storage_box_commodities', function (Blueprint $table) {
            $table->index(['storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->index(['source_id', 'box_id', 'storage_batch_id']);
        });
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storage_boxes_data_type_tracking_no_index;");
        Schema::table('v2_warehouses_storage_boxes', function (Blueprint $table) {
            $table->index(['tracking_no']);
        });
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storages_data_type_numeric_container_id_type_sour;");
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storages_data_type_storage_area_commodity_id_ware;");
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->index(['storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->index(['numeric_container_id', 'type', 'source']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("set statement_timeout=0;");
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouse_inventory_logs_event_warehouse_id_change_method_in;");
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->index(['data_type', 'event', 'warehouse_id']);
        });
        Schema::table('v2_commodity_warehouses', function (Blueprint $table) {
            $table->index(['data_type', 'warehouse_id']);
        });
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storage_box_commodities_storage_area_commodity_id;");
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storage_box_commodities_source_id_box_id_storage_;");
        Schema::table('v2_warehouses_storage_box_commodities', function (Blueprint $table) {
            $table->index(['data_type', 'storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->index(['data_type', 'source_id', 'box_id', 'storage_batch_id']);
        });
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storage_boxes_tracking_no_index;");
        Schema::table('v2_warehouses_storage_boxes', function (Blueprint $table) {
            $table->index(['data_type', 'tracking_no']);
        });
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storages_numeric_container_id_type_source_index;");
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouses_storages_storage_area_commodity_id_warehouse_id_c;");
        Schema::table('v2_warehouses_storages', function (Blueprint $table) {
            $table->index(['data_type', 'storage_area', 'commodity_id', 'warehouse_id', 'container_id']);
            $table->index(['data_type', 'numeric_container_id', 'type', 'source']);
        });
    }
}
