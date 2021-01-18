<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddShippingChannelMetaToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->jsonb('shipping_channel_meta')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropColumn('shipping_channel_meta');
        });
    }
}
