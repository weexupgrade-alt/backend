<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('outbound_order_boxes', function (Blueprint $table) {
            // delivery_id 字段可以为null
            $table->unsignedBigInteger('delivery_id')->nullable()->comment('发货单id')->change();
        });

//        Schema::table('outbound_order_temp_boxes', function (Blueprint $table) {
//            // 把 delivery_id 字段改名为： order_id
//            $table->renameColumn('delivery_id', 'order_id');
//        });
//
//        Schema::table('outbound_order_temp_items', function (Blueprint $table) {
//            // 把 delivery_id 字段改名为： order_id
//            $table->renameColumn('delivery_id', 'order_id');
//        });
    }

    public function down(): void
    {
        Schema::table('outbound_order_boxes', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_id')->comment('发货单id')->change();
        });

//        Schema::table('outbound_order_temp_boxes', function (Blueprint $table) {
//            // 把 order_id 字段改名为： delivery_id
//            $table->renameColumn('order_id', 'delivery_id');
//        });
//
//        Schema::table('outbound_order_temp_items', function (Blueprint $table) {
//            // 把 order_id 字段改名为： delivery_id
//            $table->renameColumn('order_id', 'delivery_id');
//        });

    }
};
