<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('order_addresses', function (Blueprint $table) {
            $table->integer('is_residence')->default(0)->comment('是否是住宅地址');
        });
    }

    public function down()
    {
        Schema::table('order_addresses', function (Blueprint $table) {
            $table->dropColumn('is_residence');
        });
    }
};
