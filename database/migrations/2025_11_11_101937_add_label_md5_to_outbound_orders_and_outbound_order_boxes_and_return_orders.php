<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLabelMd5ToOutboundOrdersAndOutboundOrderBoxesAndReturnOrders extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->string('label_md5')->nullable()->comment('包含 label MD5 信息的文件后缀');
        });

        Schema::table('outbound_order_boxes', function (Blueprint $table) {
            $table->string('label_md5')->nullable()->comment('包含 label MD5 信息的文件后缀');
        });

        Schema::table('return_orders', function (Blueprint $table) {
            $table->string('label_md5')->nullable()->comment('包含 label MD5 信息的文件后缀');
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
            $table->dropColumn('label_md5');
        });

        Schema::table('outbound_order_boxes', function (Blueprint $table) {
            $table->dropColumn('label_md5');
        });

        Schema::table('return_orders', function (Blueprint $table) {
            $table->dropColumn('label_md5');
        });
    }
}
