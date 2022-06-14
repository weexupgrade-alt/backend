<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBulkWarehousesStorageBatchTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_warehouses_put_storage_batch', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary()->comment('表描述：按大宗商品的一次上架操作为一个批次，记录该批次上架时的信息');
            $table->bigInteger('user_id')->unsigned()->comment('快照上架时的user id');
            $table->bigInteger('warehouse_id')->unsigned()->comment('快照上架时的仓库 id');
            $table->string('source')->comment('快照上架时的货物来源');
            $table->bigInteger('source_id')->unsigned()->nullable()->comment('来源的id, 允许null，历史数据很可能是null');
            $table->timestamp('put_at')->comment('批次首次上架时间，也可能由来源计算转换而来。注意和批次中各item的put_on_at不一定相同');
            $table->softDeletes();
            $table->timestamps();
            $table->index('created_at');
            $table->index('put_at');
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
        Schema::dropIfExists('bulk_warehouses_put_storage_batch');
    }
}
