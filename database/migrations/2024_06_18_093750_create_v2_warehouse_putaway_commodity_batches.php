<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2WarehousePutawayCommodityBatches extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_warehouse_putaway_commodity_batches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型:小包/大宗/通用三种类型');
            $table->bigInteger('parent_batch_id')->comment('bulk_warehouses_put_storage_batch的id');
            $table->bigInteger('commodity_id')->comment('大宗商品id');
            $table->softDeletes();
            $table->timestamps();
            $table->string('currency', 5)->default('USD')->comment('多币种参数');

            $table->unique(['parent_batch_id', 'commodity_id']);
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
        Schema::dropIfExists('v2_warehouse_putaway_commodity_batches');
    }
}
