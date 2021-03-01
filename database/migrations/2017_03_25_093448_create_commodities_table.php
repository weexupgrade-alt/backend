<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateCommoditiesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('commodities', function (Blueprint $table) {
            $table->increments('id');
            $table->string('SKU')->index();
            $table->string('barCode')->nullable()->unique();
            $table->string('declareEnglishName');
            $table->string('declareChineseName');
            $table->string('description')->nullable();
            $table->decimal('declareValue');
            $table->decimal('weight');
            $table->decimal('width');
            $table->decimal('height');
            $table->decimal('length');
            $table->string('platformSKU')->nullable();
            $table->string('hsCode')->nullable();
            $table->string('provenance')->nullable();
            $table->boolean('hasBattery')->nullable();
            $table->enum('state', ['enabled', 'disabled'])->default('enabled');
            $table->string('image')->nullable();
            $table->string('url')->nullable();
            $table->integer('category_id')->unsigned()->nullable();
            //            $table->foreign('category_id')->references('id')->on('commodity_categories');

            $table->integer('sorting_count')->default(0);
            $table->integer('user_id')->unsigned();
            $table->foreign('user_id')->references('id')->on('users');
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
        Schema::dropIfExists('commodities');
    }
}
