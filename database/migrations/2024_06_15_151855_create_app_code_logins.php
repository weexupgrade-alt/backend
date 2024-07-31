<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('app_code_logins', function (Blueprint $table) {
            $table->id();
            $table->string('code')->index();
            $table->bigInteger('admin_id')->index();
            $table->timestamp('used_at')->nullable()->commnet('登录时间');
            $table->timestamp('expired_at')->commnet('过期时间');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('app_code_logins');
    }
    /**
     * 目前系统内所有的时间字段都不带时区
      SET statement_timeout=0;
      ALTER TABLE app_code_logins ALTER used_at TYPE timestamp
      ALTER TABLE app_code_logins ALTER expired_at TYPE timestamp
     */
};
