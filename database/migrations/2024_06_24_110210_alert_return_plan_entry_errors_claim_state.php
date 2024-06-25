<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AlertReturnPlanEntryErrorsClaimState extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('return_plan_entry_errors', function (Blueprint $table) {
            $table->string('claim_state')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('return_plan_entry_errors', function (Blueprint $table) {
            $table->dropColumn('claim_state');
        });
    }
}
