<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_storage_putaway_hold_logs', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->nullable()->comment('产品ID')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_storage_putaway_hold_logs', function (Blueprint $table) {
            $table->bigInteger('commodity_id')->comment('产品ID')->change();
        });
    }
};
