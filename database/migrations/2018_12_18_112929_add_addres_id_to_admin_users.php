<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddAddresIdToAdminUsers extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->integer('default_warehouse')->default(1);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->integer('default_warehouse')->default(1);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropColumn('default_warehouse');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('default_warehouse');
        });
    }
}
