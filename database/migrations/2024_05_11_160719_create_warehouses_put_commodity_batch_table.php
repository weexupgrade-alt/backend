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
        Schema::create('warehouses_put_commodity_batch', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('表描述：bulk_warehouses_put_storage_batch的按商品种类分开的记录');
            $table->bigInteger('parent_batch_id')->comment('bulk_warehouses_put_storage_batch的id');
            $table->bigInteger('commodity_id')->comment('大宗商品id');
            $table->unique(['parent_batch_id', 'commodity_id']);
            $table->softDeletes();
            $table->timestamps();
            $table->string('currency', 5)->default('USD')->comment('多币种参数');

            $table->index(['parent_batch_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('warehouses_put_commodity_batch');
    }
};
