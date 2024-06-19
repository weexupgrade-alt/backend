<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2WarehousePutawayStorageBatches extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_warehouse_putaway_storage_batches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型:小包/大宗/通用三种类型');
            $table->bigInteger('user_id')->comment('快照上架时的user id');
            $table->bigInteger('warehouse_id')->comment('快照上架时的仓库 id');
            $table->string('source')->comment('快照上架时的货物来源');
            $table->bigInteger('source_id')->nullable()->comment('来源的id');
            $table->dateTime('put_at')->comment('批次首次上架时间');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['created_at']);
            $table->index(['put_at']);
            $table->index(['user_id']);
            $table->index(['source_id', 'source']);
            $table->index(['warehouse_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('v2_warehouse_putaway_storage_batches');
    }
}
