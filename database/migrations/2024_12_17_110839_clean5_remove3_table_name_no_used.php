<?php
// phpcs:ignoreFile

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Clean5Remove3TableNameNoUsed extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists("v1_inventory_checks");
        Schema::dropIfExists("v1_mws_accounts");
        Schema::dropIfExists("v1_timing_tasks");
        Schema::dropIfExists("v1_warehouse_storage_rakes");
        Schema::dropIfExists("v1_warehouse_storage_stacks");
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
