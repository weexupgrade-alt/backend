<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class DeleteForeignConstraintOnBulkOutboundOrderDeliveries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->dropForeign('bulk_outbound_order_deliveries_order_id_foreign');
        });

    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_order_deliveries', function (Blueprint $table) {
            $table->foreign('order_id')->references('id')->on('bulk_outbound_orders')->onDelete('cascade');
        });

    }
}
