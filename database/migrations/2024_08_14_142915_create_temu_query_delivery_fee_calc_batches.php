<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryDeliveryFeeCalcBatches extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_delivery_fee_calc_batches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('user_id')->comment('关联用户id');
            $table->bigInteger('calc_id')->comment('运费计算id');
            $table->string('batch_group_id')->index()->comment('批次组Id');
            $table->string('batch_id')->index()->comment('订单号');
            $table->string('cw_warehouse_code')->comment('合作仓仓库的代码');
            $table->string('logistics_product_code')->comment('合作仓仓库的代码');
            $table->jsonb('order_list')->comment('订单列表信息');
            $table->jsonb('price_list')->nullable()->comment('计算结果');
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
        Schema::dropIfExists('temu_query_delivery_fee_calc_batches');
    }
}
