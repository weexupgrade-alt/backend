<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 原先的 warehouse_storage_transfer_logs 表，用途和很多字段都发生了变化，所以重建
        Schema::dropIfExists('warehouse_storage_transfer_logs');

        Schema::create('warehouse_storage_transfer_logs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary();
            $table->unsignedBigInteger('from_warehouses_storages_id')->comment('来源储位ID');
            $table->unsignedBigInteger('to_warehouses_storages_id')->comment('目标储位ID');
            $table->unsignedBigInteger('from_container_id')->comment('来源储位序号');
            $table->unsignedBigInteger('to_container_id')->comment('目标储位序号');
            $table->string('from_storage_area', 255)->comment('来源储位区域');
            $table->string('to_storage_area', 255)->comment('目标储位区域');
            $table->unsignedBigInteger('warehouse_id')->comment('仓库ID');
            $table->unsignedBigInteger('commodity_id')->comment('商品ID');
            $table->integer('count')->comment('转移数量');
            $table->unsignedBigInteger('batch_id')->comment('批次ID');
            $table->unsignedBigInteger('user_id')->comment('用户ID');
            $table->string('source', 255)->comment('来源');
            $table->unsignedBigInteger('source_id')->comment('来源ID');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_storage_transfer_logs');
    }
};
