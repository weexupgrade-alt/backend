<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class ChangeUserStatementState extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('user_statements', function (Blueprint $table) {
            $table->decimal('beforeAmount')->change();
            $table->decimal('afterAmount')->change();
            $table->decimal('in')->default(0)->change();
            $table->decimal('out')->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        //
    }
}
