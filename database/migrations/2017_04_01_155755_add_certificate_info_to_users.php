<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddCertificateInfoToUsers extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('user_type', ['personal', 'company'])->nullable();
            $table->string('name')->nullable();
            $table->string('certificate_no')->nullable();
            $table->string('certificate_image')->nullable();
            $table->boolean('certified')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('user_type');
            $table->dropColumn('name');
            $table->dropColumn('certificate_no');
            $table->dropColumn('certificate_image');
        });
    }
}
