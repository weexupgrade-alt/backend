<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPaidAtToBulkStorageBoxItems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('bulk_storage_box_items', function (Blueprint $table) {
            $table->dateTime('last_executed_at')->nullable()->comment("扣费脚本执行时间");
            $table->dateTime('last_paid_at')->nullable()->comment("扣费时间");
            $table->dateTime('next_paid_at')->nullable()->comment("下次扣费时间");
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('bulk_warehouse_entry_box_items', function (Blueprint $table) {
            $table->dropColumn(['last_executed_at', 'last_paid_at', 'next_paid_at']);
        });
    }
}
