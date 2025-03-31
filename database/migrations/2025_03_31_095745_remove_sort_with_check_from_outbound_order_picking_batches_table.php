<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RemoveSortWithCheckFromOutboundOrderPickingBatchesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("ALTER TABLE outbound_order_picking_batches DROP CONSTRAINT IF EXISTS batch_outbound_orders_sort_with_check;");
        Schema::table('outbound_order_picking_batches', function (Blueprint $table) {
            $table->string('sort_with')->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("ALTER TABLE outbound_order_picking_batches ADD CONSTRAINT batch_outbound_orders_sort_with_check CHECK (sort_with IN ('manual','robot'));");
    }
}
