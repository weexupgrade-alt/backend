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
            $table->bigInteger('batch_id')->index()->comment('履约单id');
            $table->bigInteger('outbound_order_id')->nullable()->index()->comment('出库单id');
            $table->string('batch_order_no')->index()->comment('履约单号，主键');
            $table->string('state')->comment('发货单跟进状态');
            $table->jsonb('split_order_list')->nullable()->comment('拆单数据');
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
        Schema::dropIfExists('temu_query_batch_order_lists');
    }
}
