<?php

use App\Warehouse;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('warehouses_storage_commodities_backlogs', function (Blueprint $table) {
            $table->bigInteger('id')->unsigned()->primary();
            $table->string('status');
            $table->string('source');
            $table->bigInteger('source_id')->unsigned();
            $table->bigInteger('container_id')->unsigned();
            $table->bigInteger('commodity_id')->unsigned();
            $table->bigInteger('warehouse_id')->unsigned();
            $table->bigInteger('batch_id')->unsigned();
            $table->unsignedBigInteger('warehouses_storages_id')->comment("储位ID");
            $table->integer('count');
            $table->string('storage_area')->comment('存储区域')->default(Warehouse::AREA_RACK);
            $table->boolean('is_location_last_storage');
            $table->dateTime('put_on_at');
            $table->integer('serial_number');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses_storage_commodities_backlogs');
    }
};
