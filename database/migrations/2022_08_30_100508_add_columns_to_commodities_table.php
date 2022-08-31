<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddColumnsToCommoditiesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->integer('classification')->default(0)->comment("品类");
//            $table->integer('hasBattery')->comment("电池属性，0-无电池，1-含电池，2-纯电池")->change();
            $table->integer('batteryCapacity')->default(0)->comment("电池容量，单位毫安(mAh)");
            DB::statement('ALTER TABLE "public"."commodities" ALTER COLUMN "hasBattery" TYPE int4 USING "hasBattery"::int4;');
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->unsignedInteger('classification')->default(0)->comment("品类");
//            $table->integer('hasBattery')->comment("电池属性，0-无电池，1-含电池，2-纯电池")->change();
            $table->integer('batteryCapacity')->default(0)->comment("电池容量，单位毫安(mAh)");
            DB::statement('ALTER TABLE "public"."bulk_commodities" ALTER COLUMN "hasBattery" TYPE int4 USING "hasBattery"::int4;');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->dropColumn('classification');
            $table->dropColumn('batteryCapacity');
            DB::statement('ALTER TABLE "public"."commodities" ALTER COLUMN "hasBattery" TYPE bool USING "hasBattery"::bool;');
        });
        Schema::table('bulk_commodities', function (Blueprint $table) {
            $table->dropColumn('classification');
            $table->dropColumn('batteryCapacity');
            DB::statement('ALTER TABLE "public"."bulk_commodities" ALTER COLUMN "hasBattery" TYPE bool USING "hasBattery"::bool;');
        });
    }
}
