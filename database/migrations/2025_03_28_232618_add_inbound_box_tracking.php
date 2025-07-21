<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            // @codingStandardsIgnoreLine
            $table->string('tracking_no')->nullable()->comment('箱子tracking_no');
            $table->string('state')->default('draft')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('inbound_order_boxes', function (Blueprint $table) {
            $table->dropColumn('tracking_no');
            $table->dropColumn('state');
        });
    }
};
