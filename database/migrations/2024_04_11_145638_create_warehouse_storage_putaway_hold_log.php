<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWarehouseStoragePutawayHoldLog extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_storage_putaway_hold_logs', function (Blueprint $table) {
            $table->id();
            $table->string("source_type")->index()->comment("来源类型");
            $table->string("orderable_id")->nullable()->comment("订单ID");
            $table->string("orderable_type")->nullable()->comment("订单类型");
            $table->bigInteger("admin_id")->comment("操作HOST");
            $table->bigInteger("warehouse_id")->index()->comment("仓库ID");
            $table->bigInteger("container_id")->index()->comment("储位ID");
            $table->string("storage_area")->index()->comment("储位类型");
            $table->bigInteger("commodity_id")->comment("产品ID");
            $table->integer("count")->comment("产品数量");
            $table->timestamp("held_at")->comment("锁定时间");
            $table->timestamp("released_at")->nullable()->index()->comment("释放时间");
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
        Schema::dropIfExists('warehouse_storage_putaway_hold_logs');
    }
}
