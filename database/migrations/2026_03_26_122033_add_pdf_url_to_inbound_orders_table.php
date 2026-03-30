<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPdfUrlToInboundOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('inbound_orders', function (Blueprint $table) {
            $table->json('pdf_url')->nullable()->comment('入库单打印 PDF URL, JSON格式: {"100*100":"url1", "100*150":"url2"}');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('inbound_orders', function (Blueprint $table) {
            $table->dropColumn('pdf_url');
        });
    }
}
