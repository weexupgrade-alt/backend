<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddUnionIndexToV2WarehouseInventoryLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("DROP INDEX IF EXISTS public.v2_warehouse_inventory_logs_data_type_event_index;");
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->index([
                'data_type',
                'event',
                'warehouse_id'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('v2_warehouse_inventory_logs', function (Blueprint $table) {
            $table->dropIndex([
                'data_type',
                'event',
                'warehouse_id'
            ]);
        });

        DB::statement("CREATE INDEX v2_warehouse_inventory_logs_data_type_event_index ON v2_warehouse_inventory_logs USING btree (data_type, event);");
    }
}
