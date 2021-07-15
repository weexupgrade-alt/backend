<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFieldsToModelLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            $table->string('change_method', 30)->nullable()->after('meta')->comment('类型');
            $table->integer('add_quantity')->nullable()->default(0)->after('change_method')->comment('添加数量');
            $table->integer('deduce_quantity')->nullable()->default(0)->after('add_quantity')->comment('减少数量');
            $table->integer('before_quantity')->nullable()->default(0)->after('deduce_quantity')->comment('修改前数量');
            $table->integer('after_quantity')->nullable()->default(0)->after('add_quantity')->comment('修改后数量');
            $table->integer('commodity_id')->nullable()->default(0)->after('after_quantity')->comment('商品id');
            $table->string('commodity_name', 255)->nullable()->default('')->after('commodity_id')->comment('商品名称');
            $table->string('commodity_barcode', 255)->nullable()->default('')->after('commodity_name')->comment('商品条码');
            $table->integer('container_id')->nullable()->after('commodity_barcode')->comment('储位id');
            $table->string('container', 25)->nullable()->after('container_id')->comment('储位');
            $table->integer('order_id')->nullable()->default(0)->after('container')->comment('订单id');
            $table->string('order_no', 50)->nullable()->default(0)->after('order_id')->comment('订单编号');
            $table->integer('entry_id')->nullable()->default(0)->after('order_no')->comment('入库单id');
            $table->string('entry_no', 50)->nullable()->default(0)->after('entry_id')->comment('入库单号');
            $table->integer('user_id')->nullable()->default(0)->after('entry_no')->comment('用户id');

        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('model_logs', function (Blueprint $table) {
            //
        });
    }
}
