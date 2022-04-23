<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPaidAtToWarehousesStorageCommodities extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->dateTime('released_at')->nullable()->comment('释放时间');
            $table->dateTime('last_paid_at')->nullable()->comment('最后一次支付时间');
            $table->dateTime('next_paid_at')->nullable()->comment('下次支付时间');
            $table->dateTime('last_executed_at')->nullable()->comment('最后一次执行时间');
            $table->index('container_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouses_storage_commodities', function (Blueprint $table) {
            $table->dropColumn('');
            $table->dropColumn('');
            $table->dropColumn('');
            $table->dropColumn('');
            $table->dropIndex('container_id');

        });
    }
}
