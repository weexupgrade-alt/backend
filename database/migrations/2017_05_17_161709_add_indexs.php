<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddIndexs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('order_addresses', function (Blueprint $table) {
            $table->index('country');
            $table->index('phone');
            $table->index('contact_name');
            $table->index('city');
            $table->index('state');
        });

        Schema::table('commodities', function (Blueprint $table) {
            $table->index('barCode');
            $table->index('sorting_count');
            $table->index('category_id');
        });

        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->index('tracking_no');
            $table->index('shipping_channel_key');
            $table->index('ref_no');
            $table->index('state');
            $table->index('user_id');
        });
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
