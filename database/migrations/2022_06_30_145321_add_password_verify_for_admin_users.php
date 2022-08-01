<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPasswordVerifyForAdminUsers extends Migration
{
    public function up()
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->tinyInteger('password_verify')->default(1)->comment('密码是否符合标准，默认是1，因为只要能创建账号和修改密码，默认都是符合标准的。');
        });
    }

    public function down()
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropColumn('password_verify');
        });
    }
}
