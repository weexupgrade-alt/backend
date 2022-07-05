<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBulkWarehousesPutCommodityBatchTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_warehouses_put_commodity_batch', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary()->comment('表描述：bulk_warehouses_put_storage_batch的按商品种类分开的记录');
            $table->bigInteger('parent_batch_id')->unsigned()->comment('bulk_warehouses_put_storage_batch的id');
            $table->bigInteger('commodity_id')->unsigned()->comment('大宗商品id');
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['parent_batch_id', 'commodity_id']);
            $table->index('parent_batch_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bulk_warehouses_put_commodity_batch');
    }
}
