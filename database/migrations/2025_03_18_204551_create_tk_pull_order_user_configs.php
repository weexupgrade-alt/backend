<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTkPullOrderUserConfigs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tk_pull_order_user_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('至美通用户 ID');
            $table->unsignedBigInteger('third_party_shop_info_id')->nullable()->comment('第三方店铺信息 ID');
            $table->boolean('first_pull')->default(true)->comment('是否首次拉取');
            $table->boolean('enable')->default(true)->comment('是否启用');
            $table->integer('interval_time')->comment('拉取间隔');
            $table->string('interval_time_unit')->comment('拉取间隔单位 MINUTE|HOUR|DAY');
            $table->integer('pull_time_start')->nullable()->comment('本次拉取开始时间 包含');
            $table->integer('pull_time_end')->nullable()->comment('本次拉取结束时间 不包含');
            $table->integer('next_pull_time_start')->nullable()->comment('下次拉取开始时间 包含');
            $table->timestamps();
            $table->softDeletes();
        });
        // 添加索引
        Schema::table('tk_pull_order_user_configs', function (Blueprint $table) {
            $table->index('user_id', 'tk_pull_order_user_configs_user_id_index');
            $table->index('third_party_shop_info_id', 'tk_pull_order_user_configs_third_party_shop_info_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('tk_pull_order_user_configs');
    }
}
