<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddOriginTrackingNumberToTemuQueryBulkBatchOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('temu_query_bulk_batch_orders', function (Blueprint $table) {
            $table->string('origin_tracking_number')->nullable()->comment('原始追踪号');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('temu_query_bulk_batch_orders', function (Blueprint $table) {
            $table->dropColumn('origin_tracking_number');
        });
    }
}
