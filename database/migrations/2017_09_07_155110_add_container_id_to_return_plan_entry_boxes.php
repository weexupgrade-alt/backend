<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddContainerIdToReturnPlanEntryBoxes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->string('container_id')->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('return_plan_entry_boxes', function (Blueprint $table) {
            $table->dropColumn('container_id');
        });
    }
}
