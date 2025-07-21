<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// @codingStandardsIgnoreStart
return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_order_picking_batches', function (Blueprint $table) {
            // @codingStandardsIgnoreLine
            $table->jsonb('layer')->default(json_encode([1]))->comment('批次发货对应储位层数');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_order_picking_batches', function (Blueprint $table) {
            $table->dropColumn('layer');
        });
    }
};
// @codingStandardsIgnoreEnd
