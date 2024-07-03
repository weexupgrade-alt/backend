<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateV2WarehouseInventoryLogHistoriesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('v2_warehouse_inventory_log_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('data_type', 50)->comment('类型。小包/大宗/通用三种类型');
            $table->string('logable_type')->nullable()->comment('日志对应类的类型');
            $table->string('logable_id', 64)->nullable()->comment('日志对应类的id');
            $table->string('event')->nullable()->comment('事件');
            $table->jsonb('meta')->nullable()->comment('额外数据记录');
            $table->bigInteger('warehouse_id')->comment('仓库id');
            $table->string('change_method')->nullable();
            $table->integer('add_quantity')->default(0)->comment('新增数量');
            $table->integer('deduce_quantity')->default(0)->comment('减少数量');
            $table->integer('before_quantity')->default(0)->comment('之前数量');
            $table->integer('after_quantity')->default(0)->comment('之后数量');
            $table->bigInteger('commodity_id')->nullable()->default(0)->comment('产品id');
            $table->string('commodity_name')->nullable()->comment('产品名称');
            $table->string('commodity_barcode')->nullable()->comment('产品条码');
            $table->string('container_id', 10240)->nullable()->comment('储位编号');
            $table->string('container', 10240)->nullable()->comment('储位编号');
            $table->bigInteger('order_id')->nullable()->comment('订单id');
            $table->string('order_no', 50)->nullable()->comment('订单编号');
            $table->bigInteger('entry_id')->nullable()->comment('头程id');
            $table->string('entry_no', 50)->nullable()->comment('头程编号');
            $table->bigInteger('user_id')->nullable()->comment('用户id');
            $table->string('order_type', 30)->nullable()->comment('订单类型');
            $table->string('request_id', 40)->nullable()->comment('请求唯一ID');
            $table->string('remark')->nullable()->comment('备注');
            $table->string('storage_area_old')->nullable()->comment('老的储位区域');
            $table->string('total_quantity')->nullable()->comment('总的数量');
            $table->integer('before_maxcount')->nullable()->comment('之前最大容量');
            $table->integer('after_maxcount')->nullable()->comment('之后最大容量');
            $table->string('storage_area')->nullable()->comment('储位区域');
            $table->timestamps();
            $table->softDeletes();

            //索引
            $table->index('commodity_id');
            $table->index(['created_at', 'data_type']);
            $table->index(['updated_at', 'data_type']);
            $table->index('user_id');
            $table->index(['data_type', 'event']);
            $table->index('meta', 'v2_warehouse_inventory_log_histories_meta_index', 'gin');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('v2_warehouse_inventory_log_histories');
    }
}
