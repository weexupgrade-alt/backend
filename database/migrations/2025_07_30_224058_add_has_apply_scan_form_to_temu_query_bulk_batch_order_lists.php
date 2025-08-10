<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddHasApplyScanFormToTemuQueryBulkBatchOrderLists extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('temu_query_bulk_batch_order_lists', function (Blueprint $table) {
            $table->boolean('has_apply_scan_form')->default(false)->comment('是否已申请ScanForm');
        });
        // 创建索引
        Schema::table('temu_query_bulk_batch_order_lists', function (Blueprint $table) {
            $table->index('has_apply_scan_form', 'temu_query_bulk_batch_order_lists_has_apply_scan_form');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('temu_query_bulk_batch_order_lists', function (Blueprint $table) {
            $table->dropColumn('has_apply_scan_form');
        });
    }
}
