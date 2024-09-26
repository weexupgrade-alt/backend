<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryBatchOrderLists extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_batch_order_lists', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('user_id')->comment('关联用户id');
            $table->bigInteger('batch_id')->comment('履约单id');
            $table->string('batch_order_no')->comment('履约单号，主键');
            $table->bigInteger('outbound_order_id')->nullable()->comment('出库单id');
            $table->string('state')->comment('发货单跟进状态');
            $table->jsonb('split_order_list')->nullable()->comment('拆单数据');
            $table->string('delete_reason')->nullable()->comment('删除原因');
            $table->timestamps();
            $table->softDeletes();
        });

        // 创建索引
        Schema::table('temu_query_batch_order_lists', function (Blueprint $table) {
            $table->index('user_id', 'temu_query_batch_order_lists_user_id_index');
            $table->index('batch_id', 'temu_query_batch_order_lists_batch_id_index');
            $table->index('state', 'temu_query_batch_order_lists_state_index');
            $table->index('outbound_order_id', 'temu_query_batch_order_lists_outbound_order_id_index');
            $table->index('batch_order_no', 'temu_query_batch_order_lists_batch_order_no_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_query_batch_order_lists');
    }
}
