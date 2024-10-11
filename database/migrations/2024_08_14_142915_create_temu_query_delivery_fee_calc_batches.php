<?php
// phpcs:ignoreFile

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
            $table->string('batch_group_id')->comment('批次组Id');
            $table->string('batch_id')->comment('订单号');
            $table->string('cw_warehouse_code')->comment('合作仓仓库的代码');
            $table->string('logistics_product_code')->comment('合作仓仓库的代码');
            $table->boolean('can_delivery')->default(true)->comment('是否可送达');
            $table->string('can_not_delivery_reason')->nullable()->comment('不可送达原因');
            $table->jsonb('order_list')->comment('订单列表信息');
            $table->jsonb('price_list')->nullable()->comment('计算结果');
            $table->timestamps();
            $table->softDeletes();
        });
        // Add index
        Schema::table('temu_query_delivery_fee_calc_batches', function (Blueprint $table) {
            $table->index('calc_id','temu_query_delivery_fee_calc_batches_calc_id_index');
            $table->index('batch_group_id','temu_query_delivery_fee_calc_batches_batch_group_id_index');
            $table->index('batch_id','temu_query_delivery_fee_calc_batches_batch_id_index');
            $table->index('user_id','temu_query_delivery_fee_calc_batches_user_id_index');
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
