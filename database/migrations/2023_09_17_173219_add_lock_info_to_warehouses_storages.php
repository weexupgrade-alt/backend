<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->integer('lock_count')->default(0)->comment('锁定库存数量');
            $table->bigInteger('take_batch_id')->unsigned()->nullable()->comment('指针，当前可拿最早批次');
            $table->dateTime('take_batch_time')->nullable()->comment("当前可拿最早批次上架时间");
        });
    }

    public function down(): void
    {
        Schema::table('warehouses_storages', function (Blueprint $table) {
            $table->dropColumn('lock_count');
            $table->dropColumn('take_batch_id');
            $table->dropColumn('take_batch_time');
        });
    }
};
