<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuQueryEntries extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_query_entries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('stock_apply_sn')->index()->comment('备货单号，主键');
            $table->string('cw_provider_code')->comment('服务商code');
            $table->string('cw_provider_name')->comment('服务商名称');
            $table->string('platform',15)->comment('备平台,默认Temu');
            $table->string('cw_warehouse_code')->comment('合作仓仓库的代码');
            $table->string('cw_warehouse_name')->comment('合作仓仓库的名称');
            $table->integer('expect_finish_ts')->comment('预期送到海外仓时间，秒级时间戳');
            $table->boolean('require_pick_up_service')->comment('是否需要提货服务');
            $table->string('pick_up_address')->nullable()->comment('提货地址');
            $table->string('container_no')->nullable()->comment('集装箱柜号，当状态为离港时必传');
            $table->string('remark')->nullable()->comment('备注');
            $table->string('state')->comment('备货单跟进状态');
            $table->bigInteger('user_id')->comment('关联用户id');
            $table->string('entryable_type')->nullable()->comment('关联订单类型');
            $table->bigInteger('entryable_id')->nullable()->comment('关联订单id');
            $table->bigInteger('warehouse_id')->comment('关联仓库id');
            $table->softDeletes();
            $table->timestamps();
            // 公共参数
            $table->string('cw_access_token')->nullable();
            $table->string('cw_app_key')->nullable();
            $table->string('interface_type')->nullable();
            $table->string('source_app_key')->nullable();
            $table->string('target_app_key')->nullable();
            $table->string('scene_id')->nullable();
            $table->string('sign')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_query_entries');
    }
}
