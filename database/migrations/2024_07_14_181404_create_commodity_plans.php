<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCommodityPlans extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('commodity_plans', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('ID');
            $table->string('plan_type', 50)->comment('类型:合并/保留/修改/删除');
            $table->integer('user_id')->unsigned()->nullable()->index()->comment('客户id');
            $table->bigInteger('from_commodity_id')->index()->comment('来源ID');
            $table->bigInteger('to_commodity_id')->nullable()->index()->comment('去向ID');
            $table->string('state')->default('draft')->index()->comment('计划状态');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('commodity_plans');
    }
}
