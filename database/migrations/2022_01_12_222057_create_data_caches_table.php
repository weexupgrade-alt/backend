<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDataCachesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('data_caches')) {
            Schema::create('data_caches', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->jsonb('version')->nullable();
                $table->text('field1')->nullable();
                $table->text('field2')->nullable();
                $table->jsonb('field3')->nullable();
                $table->jsonb('field4')->nullable();
                $table->jsonb('field5')->nullable();
                $table->timestamps();
                //$table->primary('id');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('data_caches');
    }
}
