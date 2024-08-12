<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryBulkBatchOrderLists extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_bulk_batch_order_lists', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('batch_order_no')->index()->comment('履约单号，主键');
            $table->bigInteger('bulk_batch_id')->index()->comment('履约单id');
            $table->bigInteger('bulk_outbound_order_id')->nullable()->index()->comment('出库单id');
            $table->string('order_sn')->comment('订单编码');
            $table->string('cw_sku_code')->comment('合作仓商品编码');
            $table->integer('qty')->comment('商品数量');
            $table->bigInteger('commodity_id')->nullable()->comment('商品id');
            $table->bigInteger('user_id')->nullable()->comment('关联用户id');
            $table->string('state')->comment('发货单跟进状态');
            $table->string('orderable_type')->nullable()->comment('关联订单类型');
            $table->bigInteger('orderable_id')->nullable()->comment('关联订单id');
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
        Schema::dropIfExists('temu_query_bulk_batch_order_lists');
    }
}
