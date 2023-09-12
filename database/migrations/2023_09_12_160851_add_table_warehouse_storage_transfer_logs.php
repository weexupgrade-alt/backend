<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTableWarehouseStorageTransferLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_storage_transfer_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('status', 255)->comment('转移状态');
            $table->bigInteger('from_container_id')->comment('来源储位ID');
            $table->bigInteger('to_container_id')->comment('目标储位ID');
            $table->string('from_storage_area', 255)->comment('来源储位区域');
            $table->string('to_storage_area', 255)->comment('目标储位区域');
            $table->bigInteger('warehouse_id')->comment('仓库ID');
            $table->bigInteger('commodity_id')->comment('商品ID');
            $table->integer('count')->comment('转移数量');
            $table->foreignId('batch_id')->comment('批次ID')->constrained('warehouses_storage_commodities');
            $table->bigInteger('user_id')->comment('用户ID');
            $table->string('source', 255)->comment('来源');
            $table->bigInteger('source_id')->comment('来源ID');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('warehouse_storage_transfer_logs');
    }
}
