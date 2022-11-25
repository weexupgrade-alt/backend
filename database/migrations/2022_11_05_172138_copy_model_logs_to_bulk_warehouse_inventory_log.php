<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CopyModelLogs extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement("CREATE TABLE bulk_warehouse_inventory_logs as select * from model_logs limit 0");
        DB::statement("insert into model_logs_copy select * from model_logs");
        Schema::table('model_logs_copy', function (Blueprint $table) {
            $table->string('request_id',40)->nullable()->comment('请求唯一ID');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('model_logs_copy');
    }
}
