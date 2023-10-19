<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->string('storage_area', 255)->nullable()->default('rack')->comment('区域类型（流通区，密集区）');
            $table->integer('maxcount')->default(0)->comment('最大数量');
            $table->boolean('is_full')->default(false)->comment('是否占满');
            $table->integer('lock_count')->default(0)->comment('锁定库存数量');
            $table->bigInteger('take_batch_id')->unsigned()->nullable()->comment('指针，当前可拿最早批次');
            $table->dateTime('take_batch_time')->nullable()->comment("当前可拿最早批次上架时间");
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->dropColumn([
                'storage_area',
                'maxcount',
                'is_full',
                'lock_count',
                'take_batch_id',
                'take_batch_time'
            ]);
        });
    }
};
