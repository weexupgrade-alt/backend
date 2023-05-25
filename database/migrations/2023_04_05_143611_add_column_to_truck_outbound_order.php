<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class AddColumnToTruckOutboundOrder extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->decimal('custom_fee', 10, 2)->default(0)->comment('自提费');
            $table->string('custom_contact')->nullable()->comment('自提联系人');
            $table->string('custom_mobile')->nullable()->comment('自提联系电话');
            $table->timestamp('custom_pick_time')->nullable()->comment('预约自提时间');
            $table->integer('actual_count')->unsigned()->default(0)->comment('实到件数');
            $table->json('bill_of_landing')->nullable()->comment('取货凭证');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('truck_outbound_orders', function (Blueprint $table) {
            $table->dropColumn('custom_fee');
            $table->dropColumn('custom_contact');
            $table->dropColumn('custom_mobile');
            $table->dropColumn('custom_pick_time');
            $table->dropColumn('actual_count');
            $table->dropColumn('bill_of_landing');
        });
    }
}
