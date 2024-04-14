<?php
// phpcs:ignoreFile

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateCommodityDiscardRecords extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('commodity_discard_records', function (Blueprint $table) {
            $table->bigInteger('id');
            $table->string('entry_id')->nullable();
            $table->integer('user_id')->nullable()->index();
            $table->bigInteger('warehouse_id')->nullable()->index();
            $table->string('barCode')->nullable();
            $table->string('container')->nullable();
            $table->string('tracking')->nullable();
            $table->integer('number')->nullable();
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
        Schema::dropIfExists('commodity_discard_records');
    }
}
