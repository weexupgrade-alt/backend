<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 商品表，删除仓库ID字段
 */
class CommodityRemoveWarehouseId extends Migration
{
    public function up()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->dropColumn('warehouse_id');
        });
    }

    public function down()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->unsignedInteger('warehouse_id')->nullable()->comment('仓库ID');
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->unsignedInteger('warehouse_id')->nullable()->comment('仓库ID');
        });
    }
}
