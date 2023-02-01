<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->json('extra_price_table')->nullable();
        });
    }

    public function down()
    {
        Schema::table('bulk_outbound_order_delivery_boxes', function (Blueprint $table) {
            $table->dropColumn('extra_price_table');
        });
    }
};
