<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddChargeWeightVolumeWeightToOutboundOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->jsonb('charged_meta')->nullable();
            $table->string('charged_error', 10240)->nullable();
            $table->dateTime('charged_failed_at')->nullable();
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->jsonb('charged_meta')->nullable();
            $table->string('charged_error', 10240)->nullable();
            $table->dateTime('charged_failed_at')->nullable();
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
            $table->dropColumn('charged_meta');
            $table->dropColumn('charged_error');
            $table->dropColumn('charged_failed_at');
        });
        Schema::table('bulk_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('charged_meta');
            $table->dropColumn('charged_error');
            $table->dropColumn('charged_failed_at');
        });
    }
}
