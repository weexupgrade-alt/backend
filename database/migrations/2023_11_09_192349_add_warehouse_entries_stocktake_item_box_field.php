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
        Schema::table('warehouse_entries_stocktake_item', function (Blueprint $table) {
            $table->string('box_id', 2550)->nullable()->default(1)->comment('清点对应的商品箱号，一般适用于头程');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_entries_stocktake_item', function (Blueprint $table) {
            $table->dropColumn('box_id');
        });
    }
};
