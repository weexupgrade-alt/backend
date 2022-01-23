<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexBoxIdToBulkOutboundOrderDeliveryBoxItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->index('box_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_outbound_order_delivery_box_items', function (Blueprint $table) {
            $table->dropIndex(['box_id']);
        });
    }
}
