<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFileFieldsToOutboundOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // phpcs:ignoreFile
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('packing_list_url')->nullable()->comment('装箱单文件');
            $table->string('invoice_url')->nullable()->comment('发票文件');
            $table->string('other_url')->nullable()->comment('其他文件');
        });
    }
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropColumn([
                'packing_list_url',
                'invoice_url',
                'other_url',
            ]);
        });
    }
}
