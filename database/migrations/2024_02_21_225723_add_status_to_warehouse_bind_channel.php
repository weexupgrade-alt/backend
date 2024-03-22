<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('warehouse_bind_channels', function (Blueprint $table) {
            $table->boolean('status')->default(\true)->comment('true 启用。false 禁用。');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('warehouse_bind_channels', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
