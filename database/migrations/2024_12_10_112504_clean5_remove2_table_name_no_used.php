<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Clean5Remove2TableNameNoUsed extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists("v1_addresses");
        Schema::dropIfExists("v1_bulk_packing_materials");
        Schema::dropIfExists("v1_bulk_commodity_discard_records");
        Schema::dropIfExists("v1_bulk_commodity_discards");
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
