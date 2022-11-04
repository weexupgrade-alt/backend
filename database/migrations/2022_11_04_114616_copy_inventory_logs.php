<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CopyInventoryLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("CREATE TABLE inventory_logs_copy as select * from inventory_logs limit 0");
        DB::statement("insert into inventory_logs_copy select * from inventory_logs");
        Schema::table('inventory_logs_bak', function (Blueprint $table) {
            $table->unsignedInteger('request_id')->nullable()->comment('请求唯一ID');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('inventory_logs');
    }
}
