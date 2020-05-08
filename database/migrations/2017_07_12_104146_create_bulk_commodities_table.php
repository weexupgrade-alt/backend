<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkCommoditiesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_commodities', function (Blueprint $table) {
            $table->increments('id');
            $table->string('SKU')->index()->unique();
            $table->string('barCode')->nullable()->index()->unique();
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

            $table->integer('sorting_count')->default(0);
            $table->integer('user_id')->unsigned();
            $table->foreign('user_id')->references('id')->on('users');
            $table->integer('storage_count')->default(0);
            $table->softDeletes();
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
        Schema::dropIfExists('bulk_commodities');
    }
}
