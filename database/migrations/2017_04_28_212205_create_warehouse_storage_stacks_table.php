<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateWarehouseStorageStacksTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('warehouse_storage_stacks', function (Blueprint $table) {
            $table->string('container_id')->unique();
            $table->integer('commodity_id')->nullable()->index();
            //总商品数量
            $table->integer('count')->unsigned()->nullable();

            //锁住的占位数量
            $table->integer('lock_placeholder_count')->unsigned()->nullable();
            //锁解锁时间
            $table->timestamp('lock_placeholder_release_at')->index()->nullable();

            //容器商品数量为0 之后 应当释放掉商品和容器的绑定关系
            $table->timestamp('release_at')->index()->nullable();
            $table->timestamps();
            $table->primary('container_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('warehouse_storage_stacks');
    }
}
