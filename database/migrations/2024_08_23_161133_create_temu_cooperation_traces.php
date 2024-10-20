<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTemuCooperationTraces extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('temu_cooperation_traces', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('intention_trace_sn')->comment('合作意向凭证号，主键');
            $table->string('cw_provider_code')->comment('服务商code');
            $table->string('cw_provider_name')->comment('服务商名称');
            $table->string('platform')->comment('平台');
            $table->jsonb('cw_warehouse_code_list')->comment('合作仓的实际仓库代码列表');
            $table->jsonb('cw_warehouse_name_list')->comment('合作仓的实际仓库名称列表');
            $table->jsonb('service_needs')->comment('服务需求：头程(1)，海外仓(2)');
            $table->string('main_category')->comment('主营品类描述');
            $table->string('contact_name')->comment('卖家物流联系人');
            $table->string('contact_phone')->comment('卖家物流联系电话');
            $table->string('cargo_volume')->nullable()->comment('预计补货体积，单位立方分米');
            $table->string('remark')->nullable()->comment('备注');
            $table->string('state')->comment('跟进状态');
            // 公共参数
            $table->string('interface_type')->nullable();
            $table->string('source_app_key')->nullable();
            $table->string('target_app_key')->nullable();
            $table->string('scene_id')->nullable();
            $table->string('sign')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        // 添加索引
        Schema::table('temu_cooperation_traces', function (Blueprint $table) {
            $table->index('intention_trace_sn', 'temu_cooperation_traces_intention_trace_sn_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('temu_cooperation_traces');
    }
}
