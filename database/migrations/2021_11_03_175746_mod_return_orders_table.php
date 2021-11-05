<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ModReturnOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('return_orders',
            function (Blueprint $table) {
                $table->string('source', 32)->default('');
                $table->jsonb('extend_info')->default('[]');
            });


        // 生成基础数据
        DB::statement("update return_orders set source='ali' where user_id = '82528'");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('return_orders',
            function (Blueprint $table) {
                $table->dropColumn('source');
                $table->dropColumn('extend_info');
            });
    }
}
