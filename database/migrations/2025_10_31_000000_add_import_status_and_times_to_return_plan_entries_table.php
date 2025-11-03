<?php
// phpcs:ignoreFile

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddImportStatusAndTimesToReturnPlanEntriesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->enum('import_status', ['importing', 'imported'])->default('imported')->comment('导入状态：importing(导入中)、imported(导入结束)');
            $table->timestamp('import_start_time')->nullable()->comment('导入开始时间');
            $table->timestamp('import_end_time')->nullable()->comment('导入结束时间');
            $table->index('import_status');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('return_plan_entries', function (Blueprint $table) {
            $table->dropIndex(['import_status']);
            $table->dropColumn(['import_status', 'import_start_time', 'import_end_time']);
        });
    }
}