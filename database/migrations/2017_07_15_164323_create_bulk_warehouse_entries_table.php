<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateBulkWarehouseEntriesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('bulk_warehouse_entries', function (Blueprint $table) {
            $table->increments('id');
            $table->string('entryId')->unique();
            $table->string('trackingNumber')->nullable();
            $table->boolean('selfDelivery')->default(true);
            $table->decimal('weight')->default(0);
            $table->string('delivery')->nullable();
            $table->string('state')->nullable();
            $table->string('sender')->nullable();
            $table->text('address')->nullable();
            $table->string('zipCode')->nullable();
            $table->string('contact')->nullable();
            $table->text('remark')->nullable();
            $table->text('questionRemark')->nullable();
            $table->unsignedInteger('boxes_count')->nullable();

            $table->softDeletes();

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
        Schema::dropIfExists('bulk_warehouse_entries');
    }
}
