<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddFiledsToWxUsers extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('wx_users', function (Blueprint $table) {
            $table->string('nickname')->after('openid')->nullable();
            $table->string('avatar')->after('nickname')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('wx_users', function (Blueprint $table) {
            $table->dropColumn('nickname');
            $table->dropColumn('avatar');
        });
    }
}
