<?php

// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为出库单表和箱子表添加索引
 */
class AddIndexesToOutboundOrdersAndBoxesTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->index('reference_1');
            $table->index('reference_2');
        });

        Schema::table('outbound_order_boxes', function (Blueprint $table) {
            $table->index('order_id');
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
            $table->dropIndex(['reference_1']);
            $table->dropIndex(['reference_2']);
        });

        Schema::table('outbound_order_boxes', function (Blueprint $table) {
            $table->dropIndex(['order_id']);
        });
    }
}
