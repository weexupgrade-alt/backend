<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddErpInfoToOutboundorder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('erp_name')->nullable();
            $table->string('erp_order_id')->nullable();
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
            $table->dropColumn('erp_name');
            $table->dropColumn('erp_order_id');
        });
    }
}
