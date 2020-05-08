<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddActionToErrors extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('return_plan_entry_errors', function (Blueprint $table) {
            $table->string('new_barcode')->nullable();
            $table->text('images')->nullable();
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
            $table->dropColumn('new_barcode');
            $table->dropColumn('images');
        });
    }
}
