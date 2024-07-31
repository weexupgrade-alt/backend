<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddChargeDetailsPaidAtIndex extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 解除超时限制。灰度测试CREATE INDEX Time: 61476.669 ms
        DB::statement("set statement_timeout=0;");
        Schema::table('charge_details', function (Blueprint $table) {
            $table->index(['paid_at', 'chargeable_type', 'chargeable_id'],'paid_at_chargeable_type_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // 解除超时限制
        DB::statement("set statement_timeout=0;");
        Schema::table('charge_details', function (Blueprint $table) {
            $table->dropIndex('paid_at_chargeable_type_id_index');
        });
    }
}
