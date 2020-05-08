<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateStatisticalDataTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('statistical_data', function (Blueprint $table) {
            $table->increments('id');
            $table->string('barcode');
            $table->string('sku');
            $table->integer('user_id');
            $table->integer('week')->default(0);
            $table->integer('twoweek')->default(0);
            $table->integer('month')->default(0);
            $table->integer('year')->default(0);
            $table->integer('weekTotal')->default(0);
            $table->integer('lastWeekTotal')->default(0);
            $table->integer('week_status')->default(0);
            $table->integer('week_change')->default(0);
            $table->decimal('week_ratio', 10, 2)->default(0);
            $table->integer('monthTotal')->default(0);
            $table->integer('premonthTotal')->default(0);
            $table->integer('month_status')->default(0);
            $table->integer('month_change')->default(0);
            $table->decimal('month_ratio', 10, 2)->default(0);
            $table->integer('status')->default(0);
            $table->string('ctime')->default(0);
            $table->decimal('age', 10, 2)->default(0);
            $table->integer('storage_count')->default(0);
            $table->string('type')->default('common');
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
        //
    }
}
