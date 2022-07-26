<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCountryCodeToSmsCodes extends Migration
{
    public function up()
    {
        Schema::table('sms_codes', function (Blueprint $table) {
            $table->integer('mobile_country_code')->default(86);
        });
    }

    public function down()
    {
        Schema::table('sms_codes', function (Blueprint $table) {
            $table->dropColumn('mobile_country_code');
        });
    }
}
