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
            $table->bigInteger('warehouse_id')->comment('关联仓库id');
            $table->bigInteger('user_id')->comment('关联用户id');
            $table->string('stock_apply_sn')->comment('备货单号，主键');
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
            $table->string('entryable_type')->nullable()->comment('关联头程类型');
            $table->bigInteger('entryable_id')->nullable()->comment('关联头程id');
            // 公共参数
            $table->string('cw_access_token')->nullable();
            $table->string('cw_app_key')->nullable();
            $table->string('interface_type')->nullable();
            $table->string('source_app_key')->nullable();
            $table->string('target_app_key')->nullable();
            $table->string('scene_id')->nullable();
            $table->string('sign')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // 添加索引
        Schema::table('temu_query_entries', function (Blueprint $table) {
            $table->index('stock_apply_sn', 'temu_query_entries_stock_apply_sn_index');
            $table->index('state', 'temu_query_entries_state_index');
            $table->index('entryable_type', 'temu_query_entries_entryable_type_index');
            $table->index('entryable_id', 'temu_query_entries_entryable_id_index');
            $table->index('warehouse_id', 'temu_query_entries_warehouse_id_index');
            $table->index('user_id', 'temu_query_entries_user_id_index');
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
