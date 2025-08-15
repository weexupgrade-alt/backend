<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWarehouseCodeToTemuQueryBulkScanForms extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('temu_query_bulk_scan_forms', function (Blueprint $table) {
            $table->string('warehouse_code')->default('IL1')->comment('仓库代码');
        });
        // 添加索引
        Schema::table('temu_query_bulk_scan_forms', function (Blueprint $table) {
            $table->index('warehouse_code');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('temu_query_bulk_scan_forms', function (Blueprint $table) {
            $table->dropColumn('warehouse_code');
        });
    }
}
